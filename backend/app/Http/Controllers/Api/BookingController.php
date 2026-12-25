<?php

namespace App\Http\Controllers\Api;

use App\Support\TableColumns;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Shop;
use App\Models\Vehicle;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    private const BLOCKING_BOOKING_STATUSES = [
        'pending',
        'pending_payment',
        'confirmed',
        'paid',
    ];

    private const CUSTOMER_CREATE_STATUSES = ['pending', 'pending_payment'];

    private function isAdmin($user): bool
    {
        return $user && $user->role === 'admin';
    }

    private function ownsBookingShop($user, Booking $booking): bool
    {
        if (!$user) {
            return false;
        }

        $shopIds = Shop::where('owner_id', $user->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (empty($shopIds)) {
            return false;
        }

        $booking->loadMissing('vehicle');

        return in_array((int) $booking->shop_id, $shopIds, true)
            || in_array((int) ($booking->vehicle?->shop_id), $shopIds, true);
    }

    private function isBookingCustomer($user, Booking $booking): bool
    {
        return $user && (int) $booking->user_id === (int) $user->id;
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function normalizeNullableNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function normalizePositiveInteger(mixed $value, int $fallback = 1): int
    {
        if (is_numeric($value)) {
            $normalized = (int) $value;
            return $normalized > 0 ? $normalized : $fallback;
        }

        if (preg_match('/^\s*(\d+)/', (string) $value, $matches) === 1) {
            $normalized = (int) $matches[1];
            return $normalized > 0 ? $normalized : $fallback;
        }

        return $fallback;
    }

    private function getBookingQuantity(array|Booking $booking): int
    {
        return 1;
    }

    private function isBlockingBookingStatus(mixed $status): bool
    {
        return in_array(strtolower(trim((string) $status)), self::BLOCKING_BOOKING_STATUSES, true);
    }

    private function getBookingEndDate(?string $startDate, mixed $totalDays): ?Carbon
    {
        if (!$startDate) {
            return null;
        }

        $days = $this->normalizePositiveInteger($totalDays, 0);
        if ($days < 1) {
            return null;
        }

        return Carbon::parse($startDate)->startOfDay()->addDays($days);
    }

    private function prepareBookingPayload(Request $request, ?Booking $booking = null): void
    {
        $data = $booking
            ? array_merge($booking->only([
                'user_id',
                'vehicle_id',
                'shop_id',
                'coupon_id',
                'start_date',
                'total_days',
                'rider_details',
                'contact_phone',
                'daily_rate',
                'insurance_fee',
                'taxes_fee',
                'total_price',
                'status',
                'deposit_amount',
                'deposit_status',
            ]), $request->all())
            : $request->all();
        $data['user_id'] = $booking?->user_id ?? Auth::id();

        if (!array_key_exists('contact_phone', $data) && array_key_exists('phone_number', $data)) {
            $data['contact_phone'] = $data['phone_number'];
        }
        if (array_key_exists('contact_phone', $data)) {
            $data['contact_phone'] = $this->normalizeNullableString($data['contact_phone']);
        }

        if (array_key_exists('rider_details', $data)) {
            $data['rider_details'] = $this->normalizeNullableString($data['rider_details']);
        }

        foreach (['daily_rate', 'insurance_fee', 'taxes_fee', 'total_price', 'deposit_amount'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->normalizeNullableNumber($data[$field]);
            }
        }

        $request->replace($data);
    }

    private function validateVehicleAvailability(array $validated, ?Booking $ignoredBooking = null): void
    {
        if (!$this->isBlockingBookingStatus($validated['status'] ?? 'pending')) {
            return;
        }

        $vehicleId = (int) ($validated['vehicle_id'] ?? 0);
        $vehicle = Vehicle::find($vehicleId);
        if (!$vehicle) {
            return;
        }

        $requestedStart = Carbon::parse($validated['start_date'])->startOfDay();
        $requestedEnd = $this->getBookingEndDate($validated['start_date'] ?? null, $validated['total_days'] ?? null);
        if (!$requestedEnd) {
            return;
        }

        $totalVehicles = max((int) ($vehicle->total_vehicles ?? 1), 1);
        $requestedQuantity = 1;

        $overlappingQuantity = Booking::query()
            ->where('vehicle_id', $vehicleId)
            ->when($ignoredBooking?->id, function ($query, $ignoredId) {
                $query->where('id', '!=', $ignoredId);
            })
            ->get()
            ->reduce(function (int $sum, Booking $booking) use ($requestedStart, $requestedEnd) {
                if (!$this->isBlockingBookingStatus($booking->status)) {
                    return $sum;
                }

                $existingStart = $booking->start_date
                    ? Carbon::parse($booking->start_date)->startOfDay()
                    : null;
                $existingEnd = $this->getBookingEndDate(
                    $booking->start_date?->toDateString() ?? null,
                    $booking->total_days
                );

                if (!$existingStart || !$existingEnd) {
                    return $sum;
                }

                $overlaps = $requestedStart->lt($existingEnd) && $requestedEnd->gt($existingStart);
                if (!$overlaps) {
                    return $sum;
                }

                return $sum + $this->getBookingQuantity($booking);
            }, 0);

        $remainingQuantity = max($totalVehicles - $overlappingQuantity, 0);
        if ($remainingQuantity <= 0) {
            throw ValidationException::withMessages([
                'start_date' => 'Selected dates are fully booked for this vehicle.',
            ]);
        }
        if ($requestedQuantity > $remainingQuantity) {
            throw ValidationException::withMessages([
                'start_date' => "Only {$remainingQuantity} vehicle(s) are available for the selected dates.",
            ]);
        }
    }

    private function validateBookingPayload(Request $request, ?Booking $booking = null): array
    {
        $this->prepareBookingPayload($request, $booking);

        // Check if this is a status-only update
        $isStatusUpdate = $booking !== null && 
            $request->has('status') && 
            count($request->all()) === 1;

        $rules = [
            'user_id' => $isStatusUpdate ? 'sometimes|integer|exists:users,id' : 'required|integer|exists:users,id',
            'vehicle_id' => $isStatusUpdate ? 'sometimes|integer|exists:vehicles,id' : 'required|integer|exists:vehicles,id',
            'shop_id' => 'nullable|integer',
            'coupon_id' => 'nullable|integer',
            'start_date' => $isStatusUpdate ? 'nullable|date' : 'required|date',
            'total_days' => $isStatusUpdate ? 'nullable|integer|min:1' : 'required|integer|min:1',
            'rider_details' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:30',
            'daily_rate' => 'nullable|numeric|min:0',
            'insurance_fee' => 'nullable|numeric|min:0',
            'taxes_fee' => 'nullable|numeric|min:0',
            'total_price' => $isStatusUpdate ? 'nullable|numeric|min:0' : 'required|numeric|min:0',
            'status' => 'nullable|string|max:50',
            'deposit_amount' => 'nullable|numeric|min:0',
            'deposit_status' => 'nullable|string|max:50',
        ];

        $validated = $request->validate($rules);

        if (!$isStatusUpdate) {
            $this->validateVehicleAvailability($validated, $booking);
        }

        return $validated;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Booking::with(['vehicle', 'user', 'shop', 'payment'])
            ->orderBy('created_at', 'desc');

        if ($user && $user->role !== 'admin' && $user->role !== 'shop_owner') {
            // Customers: availability data for one shop (no personal details), or their own bookings.
            if ($request->filled('shop_id')) {
                // setEagerLoads([]): the model's $with would otherwise attach the customer.
                $occupancy = Booking::query()->setEagerLoads([])
                    ->where('shop_id', (int) $request->query('shop_id'))
                    ->whereNotIn('status', ['completed', 'cancelled', 'canceled', 'returned'])
                    ->get(['id', 'vehicle_id', 'shop_id', 'status', 'start_date', 'total_days']);

                return response()->json(['data' => $occupancy]);
            }

            $query->where('user_id', $user->id);
        } elseif ($user && $user->role === 'shop_owner') {
            $shopIds = \App\Models\Shop::where('owner_id', $user->id)->pluck('id');

            if ($shopIds->isEmpty()) {
                return response()->json([
                    'data' => [],
                    'message' => 'No shops found for this user. Please create a shop first.',
                ]);
            }

            // Check if shop_id column exists in bookings table
            try {
                $hasShopId = TableColumns::has('bookings', 'shop_id');
                if ($hasShopId) {
                    $query->whereIn('shop_id', $shopIds);
                } else {
                    // Fallback: filter by vehicle's shop_id if bookings doesn't have shop_id column
                    $query->whereHas('vehicle', function ($q) use ($shopIds) {
                        $q->whereIn('shop_id', $shopIds);
                    });
                }
            } catch (\Exception $e) {
                // If schema check fails, use fallback
                $query->whereHas('vehicle', function ($q) use ($shopIds) {
                    $q->whereIn('shop_id', $shopIds);
                });
            }
        }

        return response()->json($query->paginate(min(max((int) $request->query('per_page', 15), 1), 500)));
    }

    public function customerBookings()
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }
            
            $bookings = Booking::where('user_id', $user->id)
            ->with(['vehicle', 'vehicle.shop', 'shop', 'bookingStatusLogs', 'rating', 'payment'])
                ->orderBy('created_at', 'desc')
                ->get();
            
            $formattedBookings = $bookings->map(function ($booking) {
                $vehicle = $booking->vehicle;
                $shop = $vehicle ? $vehicle->shop : null;
                $vehicleDisplayName = trim((string) ($vehicle->name ?? ''));
                if ($vehicleDisplayName === '') {
                    $vehicleDisplayName = trim(implode(' ', array_filter([
                        $vehicle->brand ?? '',
                        $vehicle->model ?? '',
                    ])));
                }

                if ($vehicleDisplayName === '') {
                    $vehicleDisplayName = 'N/A';
                }

                $vehicleImage = '';
                if ($vehicle) {
                    $vehicleImage = $vehicle->image_url_full ?? $vehicle->image_url ?? '';
                }
                
                // Get status logs
                $statusLogs = $booking->bookingStatusLogs->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'booking_id' => $log->booking_id,
                        'status' => $log->status,
                        'changed_at' => $log->changed_at,
                    ];
                });
                
                return [
                    'id' => $booking->id,
                    'vehicle_id' => $booking->vehicle_id,
                    'vehicle_name' => $vehicleDisplayName,
                    'vehicle_custom_name' => $vehicle->name ?? '',
                    'vehicle_brand' => $vehicle->brand ?? '',
                    'vehicle_model' => $vehicle->model ?? '',
                    'booking_code' => 'BK-' . date('Ymd', strtotime($booking->created_at)) . '-' . str_pad($booking->id, 4, '0', STR_PAD_LEFT),
                    'shop_name' => $shop ? $shop->name : 'N/A',
                    'shop_image' => $shop ? ($shop->img_url_full ?? $shop->img_url ?? '') : '',
                    'start_date' => $booking->start_date,
                    'end_date' => $booking->start_date ? date('Y-m-d', strtotime($booking->start_date . ' + ' . ((int) $booking->total_days) . ' days')) : null,
                    'total_price' => $booking->total_price,
                    'status' => $booking->status,
                    'payment_status' => $booking->payment?->payment_status ?? 'pending',
                    'payment_method' => $booking->payment?->payment_method ?? null,
                    'is_completed' => $booking->status === 'completed' || ($booking->bookingStatusLogs && $booking->bookingStatusLogs->contains('status', 'completed')),
                    'completed_at' => $this->getCompletedAt($booking),
                    'image' => $vehicleImage,
                    'total_days' => $booking->total_days,
                    'daily_rate' => $booking->daily_rate,
                    'created_at' => $booking->created_at,
                    'contact_phone' => $booking->contact_phone,
                'status_logs' => $statusLogs,
                'rating' => $booking->rating ? [
                    'id' => $booking->rating->id,
                    'rating' => $booking->rating->rating,
                    'comment' => $booking->rating->comment,
                    'created_at' => $booking->rating->created_at,
                ] : null,
            ];
            });
            
            return response()->json($formattedBookings);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Booking list failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'Could not load bookings. Please try again.'], 500);
        }
    }

    /**
     * Get bookings for shop owner (bookings made at their shop)
     */
    /**
     * Get bookings for shop owner (bookings made at their shop)
     */
    public function shopOwnerBookings()
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }
            
            // Check if user has shop_owner role
            if (!in_array($user->role, ['shop_owner', 'admin'])) {
                return response()->json(['error' => 'Only shop owners can view shop bookings'], 403);
            }
            
            // Get all shops owned by this user
            $shops = \App\Models\Shop::where('owner_id', $user->id)->pluck('id');
            
            if ($shops->isEmpty()) {
                return response()->json([]);
            }
            
            // Get bookings for these shops with related data
              $bookings = Booking::whereIn('shop_id', $shops)
                  ->with(['vehicle.shop', 'shop', 'user', 'bookingStatusLogs', 'payment', 'rating'])
                  ->orderBy('created_at', 'desc')
                  ->get();
            
            $formattedBookings = $bookings->map(function ($booking) {
                $vehicle = $booking->vehicle;
                $shop = optional($booking)->shop;
                
                // Calculate vehicle display name - use custom name first, then fallback to brand + model
                $vehicleDisplayName = trim((string) ($vehicle->name ?? ''));
                if ($vehicleDisplayName === '') {
                    $vehicleDisplayName = trim(implode(' ', array_filter([
                        $vehicle->brand ?? '',
                        $vehicle->model ?? '',
                    ])));
                }
                if ($vehicleDisplayName === '') {
                    $vehicleDisplayName = 'N/A';
                }
                
                $vehicleImage = '';
                if ($vehicle) {
                    $vehicleImage = $vehicle->image_url_full ?? $vehicle->image_url ?? '';
                }
                
                // Get customer info
                $customer = $booking->user;
                
                // Get status logs - safely handle if null
                $statusLogs = [];
                if ($booking->bookingStatusLogs) {
                    $statusLogs = $booking->bookingStatusLogs->map(function ($log) {
                        return [
                            'id' => $log->id,
                            'booking_id' => $log->booking_id,
                            'status' => $log->status,
                            'changed_at' => $log->changed_at,
                        ];
                    });
                }
                
                return [
                    'id' => $booking->id,
                    'vehicle_id' => $booking->vehicle_id,
                    'vehicle_name' => $vehicleDisplayName,
                    'booking_code' => 'BK-' . date('Ymd', strtotime($booking->created_at)) . '-' . str_pad($booking->id, 4, '0', STR_PAD_LEFT),
                    'shop_name' => $shop ? $shop->name : 'N/A',
                    'shop_image' => $shop ? ($shop->img_url_full ?? $shop->img_url ?? '') : '',
                    'start_date' => $booking->start_date,
                    'end_date' => $booking->start_date ? date('Y-m-d', strtotime($booking->start_date . ' + ' . ((int) $booking->total_days) . ' days')) : null,
                    'total_price' => $booking->total_price,
                      'status' => $booking->status,
                      'payment_status' => $booking->payment?->payment_status
                          ?? $booking->payment_status
                          ?? 'pending',
                      'payment_method' => $booking->payment?->payment_method
                          ?? $booking->payment_method
                          ?? 'N/A',
                    'transaction_id' => $booking->payment?->transaction_id,
                    'image' => $vehicleImage,
                    'total_days' => $booking->total_days,
                    'daily_rate' => $booking->daily_rate,
                    'status_logs' => $statusLogs,
                    // Include full vehicle data
                    'vehicle' => $vehicle ? [
                        'id' => $vehicle->id,
                        'name' => $vehicle->name,
                        'brand' => $vehicle->brand,
                        'model' => $vehicle->model,
                        'fuel_type' => $vehicle->fuel_type,
                        'transmission' => $vehicle->transmission,
                        'plate' => $vehicle->plate,
                        'plate_number' => $vehicle->plate_number,
                        'status' => $vehicle->status,
                        'total_vehicles' => $vehicle->total_vehicles,
                        'rider_details' => $vehicle->rider_details,
                        'insurance_fee' => $vehicle->insurance_fee,
                        'taxes_fee' => $vehicle->taxes_fee,
                        'image_url' => $vehicle->image_url ?? '',
                        'image_url_full' => $vehicle->image_url_full ?? '',
                    ] : null,
                    // Customer info for shop owner
                    'customer_name' => $customer ? $customer->name : 'N/A',
                    'customer_email' => $customer ? $customer->email : 'N/A',
                    'customer_phone' => $booking->contact_phone ?: ($customer?->phone ?: 'N/A'),
                    'created_at' => $booking->created_at,
                    'rating' => $booking->rating ? [
                        'rating' => $booking->rating->rating,
                        'comment' => $booking->rating->comment,
                        'created_at' => $booking->rating->created_at,
                    ] : null,
                ];
            });
            
            return response()->json($formattedBookings);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Booking list failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'Could not load bookings. Please try again.'], 500);
        }
    }

    public function store(Request $request)
    {
        $validated = $this->validateBookingPayload($request);

        // The shop always comes from the vehicle, never from the client.
        $vehicle = Vehicle::find($validated['vehicle_id']);

        // Hidden shops and vehicles in maintenance cannot be booked (even through a direct link).
        if (!$this->isAdmin($request->user()) && $vehicle) {
            $vehicle->loadMissing('shop');
            if ($vehicle->shop && strtolower((string) $vehicle->shop->status) !== 'active') {
                return response()->json(['message' => 'This shop is not taking bookings right now.'], 422);
            }
            if (strtolower((string) $vehicle->status) === 'maintenance') {
                return response()->json(['message' => 'This vehicle is under maintenance and cannot be booked.'], 422);
            }
        }
        if ($vehicle?->shop_id) {
            $validated['shop_id'] = $vehicle->shop_id;
        }

        // Customers can only open new bookings; they cannot create them as paid/completed.
        if (!$this->isAdmin($request->user())) {
            $status = strtolower((string) ($validated['status'] ?? 'pending'));
            $validated['status'] = in_array($status, self::CUSTOMER_CREATE_STATUSES, true) ? $status : 'pending';
        }

        // Prices are always computed here; amounts sent by the browser are ignored.
        if ($vehicle) {
            $validated = array_merge($validated, $this->calculatePrice($vehicle, $validated));
        }

        $record = Booking::create($validated);

        // Create notification for the booking
        NotificationService::bookingCreated($record);

        $response = $record->toArray();
        $response['booking_code'] = 'BK-' . date('Ymd', strtotime($record->created_at)) . '-' . str_pad($record->id, 4, '0', STR_PAD_LEFT);

        return response()->json($response, 201);
    }

    /**
     * daily rate x days + insurance (if the customer chose it) - valid coupon.
     */
    private function calculatePrice(Vehicle $vehicle, array $input): array
    {
        $days = max(1, (int) ($input['total_days'] ?? 1));
        $dailyRate = (float) ($vehicle->price_per_day ?? 0);
        $subtotal = $dailyRate * $days;

        $wantsInsurance = (float) ($input['insurance_fee'] ?? 0) > 0;
        $insurance = $wantsInsurance ? (float) ($vehicle->insurance_fee ?? 0) : 0.0;
        $taxes = (float) ($vehicle->taxes_fee ?? 0);

        $discount = 0.0;
        $couponId = null;
        if (!empty($input['coupon_id'])) {
            $coupon = \App\Models\Coupon::find($input['coupon_id']);
            $today = now()->startOfDay();
            $valid = $coupon
                && $coupon->is_active
                && (!$coupon->valid_from || $today->gte(\Illuminate\Support\Carbon::parse($coupon->valid_from)->startOfDay()))
                && (!$coupon->valid_until || $today->lte(\Illuminate\Support\Carbon::parse($coupon->valid_until)->endOfDay()))
                && (empty($coupon->shop_id) || (int) $coupon->shop_id === (int) $vehicle->shop_id)
                && ((float) ($coupon->minimum_amount ?? 0) <= $subtotal);

            if ($valid) {
                $couponId = $coupon->id;
                $discount = $coupon->discount_percent !== null
                    ? $subtotal * ((float) $coupon->discount_percent / 100)
                    : (float) ($coupon->discount_amount ?? 0);
            }
        }

        return [
            'daily_rate' => round($dailyRate, 2),
            'insurance_fee' => round($insurance, 2),
            'taxes_fee' => round($taxes, 2),
            'coupon_id' => $couponId,
            'total_price' => round(max(0, $subtotal + $insurance + $taxes - $discount), 2),
        ];
    }

    public function show(Request $request, Booking $booking)
    {
        $user = $request->user();
        if (!$this->isAdmin($user) && !$this->isBookingCustomer($user, $booking) && !$this->ownsBookingShop($user, $booking)) {
            return response()->json(['message' => 'Unauthorized to view this booking.'], 403);
        }

        return response()->json($booking);
    }

    public function update(Request $request, Booking $booking)
    {
        $user = $request->user();
        $isStaff = $this->isAdmin($user) || $this->ownsBookingShop($user, $booking);

        if (!$isStaff) {
            if (!$this->isBookingCustomer($user, $booking)) {
                return response()->json(['message' => 'Unauthorized to update this booking.'], 403);
            }

            // A customer may only cancel their own booking.
            if (strtolower((string) $request->input('status')) !== 'cancelled') {
                return response()->json(['message' => 'You can only cancel your booking.'], 403);
            }
            if (in_array(strtolower((string) $booking->status), ['completed', 'cancelled'], true)) {
                return response()->json(['message' => 'This booking can no longer be cancelled.'], 422);
            }
            $request->replace(['status' => 'cancelled']);
        }

        $validated = $this->validateBookingPayload($request, $booking);
        
        // Track if status is changing to completed
        $oldStatus = $booking->status;
        $newStatus = $request->input('status');
        
        $booking->update($validated);
        
        // Create status log when status changes
        if ($oldStatus !== $newStatus) {
            \App\Models\BookingStatusLog::create([
                'booking_id' => $booking->id,
                'status' => $newStatus,
                'changed_at' => now()
            ]);
            
            // Send notification for all status changes
            NotificationService::bookingStatusChanged($booking, $newStatus);
        }

        return response()->json($booking->fresh());
    }

    public function destroy(Request $request, Booking $booking)
    {
        $user = $request->user();
        if (!$this->isAdmin($user) && !$this->ownsBookingShop($user, $booking)) {
            return response()->json(['message' => 'Unauthorized to delete this booking.'], 403);
        }

        $booking->delete();

        return response()->json(['message' => 'Booking deleted successfully']);
    }

    /**
     * Helper method to get completed_at timestamp from booking or status logs
     */
    private function getCompletedAt($booking)
    {
        // First check if status is 'completed'
        if ($booking->status === 'completed') {
            return $booking->updated_at;
        }
        
        // Check status logs for completed status
        if ($booking->bookingStatusLogs) {
            $completedLog = $booking->bookingStatusLogs->firstWhere('status', 'completed');
            if ($completedLog) {
                return $completedLog->changed_at;
            }
        }
        
        return null;
    }
}
