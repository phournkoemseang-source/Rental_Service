import i18n from '@/i18n'

// Browsers have no Khmer date data (Chrome prints English months for km-KH),
// so Khmer dates and data values are written out here.
const MONTHS = ['មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ']
const WEEKDAYS = ['អាទិត្យ', 'ចន្ទ', 'អង្គារ', 'ពុធ', 'ព្រហ.', 'សុក្រ', 'សៅរ៍']

const TERMS = {
  active: 'សកម្ម', inactive: 'អសកម្ម', pending: 'រង់ចាំ', confirmed: 'បានបញ្ជាក់', completed: 'បានបញ្ចប់',
  cancelled: 'បានបោះបង់', suspended: 'បានផ្អាក', blocked: 'បានបិទ', verified: 'បានផ្ទៀងផ្ទាត់', unverified: 'មិនទាន់ផ្ទៀងផ្ទាត់',
  expired: 'ផុតកំណត់', 'not started': 'មិនទាន់ចាប់ផ្តើម', paid: 'បានបង់', unpaid: 'មិនទាន់បង់', ready: 'រួចរាល់', review: 'កំពុងជួល', 'on hold': 'បានផ្អាក',
  available: 'ទំនេរ', rented: 'កំពុងជួល', maintenance: 'កំពុងថែទាំ',
  admin: 'អ្នកគ្រប់គ្រង', admins: 'អ្នកគ្រប់គ្រង', customer: 'អតិថិជន', customers: 'អតិថិជន', user: 'អ្នកប្រើប្រាស់', users: 'អ្នកប្រើប្រាស់',
  owner: 'ម្ចាស់ហាង', 'shop owner': 'ម្ចាស់ហាង', 'shop staff': 'បុគ្គលិកហាង', 'all roles': 'តួនាទីទាំងអស់',
  motorbike: 'ម៉ូតូ', motorbikes: 'ម៉ូតូ', moto: 'ម៉ូតូ', car: 'ឡាន', cars: 'ឡាន', bicycle: 'កង់', bicycles: 'កង់', bike: 'កង់',
  'motorbike rental': 'ជួលម៉ូតូ', 'car rental': 'ជួលឡាន', other: 'ផ្សេងៗ', all: 'ទាំងអស់', 'all categories': 'ប្រភេទទាំងអស់',
  automatic: 'លេខអូតូ', manual: 'លេខដៃ', gasoline: 'សាំង', petrol: 'សាំង', diesel: 'ម៉ាស៊ូត', electric: 'អគ្គិសនី', hybrid: 'ហ៊ីប្រ៊ីដ', none: 'គ្មាន',
  shops: 'ហាង', discount: 'បញ្ចុះតម្លៃ', platform: 'វេទិកា',
}

const isKhmer = () => i18n.global.locale.value === 'kh'

/** A fixed word stored in the data (status, role, vehicle type…) in the visitor's language. */
export const term = (value) => {
  if (!isKhmer() || value === null || value === undefined) return value
  return TERMS[String(value).trim().toLowerCase().replace(/_/g, ' ')] || value
}

export const shortMonths = () =>
  isKhmer() ? MONTHS : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

/** Same options as toLocaleString, with real Khmer month and day names. */
export const localDate = (value, options = {}) => {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  if (!isKhmer()) return date.toLocaleString('en-US', options)

  const { dateStyle, timeStyle, timeZone } = options
  // Shift into the requested time zone before reading the date parts.
  const local = timeZone ? new Date(date.toLocaleString('en-US', { timeZone })) : date
  const parts = []
  if (options.weekday) parts.push(WEEKDAYS[local.getDay()])
  if (options.day || dateStyle) parts.push(local.getDate())
  if (options.month || dateStyle) parts.push(MONTHS[local.getMonth()])
  if (options.year || dateStyle) parts.push(local.getFullYear())
  const time = `${String(local.getHours()).padStart(2, '0')}:${String(local.getMinutes()).padStart(2, '0')}`
  return [parts.join(' '), options.hour || timeStyle ? time : ''].filter(Boolean).join(', ')
}

/** "5 minutes ago", or the date once it is a week old. */
export const timeAgo = (value) => {
  const time = new Date(value).getTime()
  if (!value || Number.isNaN(time)) return ''
  const { t } = i18n.global
  const minutes = Math.floor((Date.now() - time) / 60000)
  if (minutes < 1) return t('justNow')
  if (minutes < 60) return t('minutesAgo', { n: minutes })
  if (minutes < 1440) return t('hoursAgo', { n: Math.floor(minutes / 60) })
  if (minutes < 10080) return t('daysAgo', { n: Math.floor(minutes / 1440) })
  return localDate(value, { year: 'numeric', month: 'short', day: 'numeric' })
}
