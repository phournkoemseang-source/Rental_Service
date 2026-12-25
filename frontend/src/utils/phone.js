// Same rule as the sign-up form.
export const isValidPhone = (value) =>
  /^\+?[\d\-()]{7,15}$/.test(String(value || '').replace(/\s/g, ''))

// Cambodian numbers are usually typed with a leading 0; WhatsApp needs 855.
export const whatsappNumber = (value) => {
  const digits = String(value || '').replace(/[^\d]/g, '')
  return digits.startsWith('0') ? `855${digits.slice(1)}` : digits
}
