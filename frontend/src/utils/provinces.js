// Khmer province names so customers can search in either language.
export const PROVINCE_KH_NAMES = {
  'Banteay Meanchey': 'បន្ទាយមានជ័យ',
  Battambang: 'បាត់ដំបង',
  'Kampong Cham': 'កំពង់ចាម',
  'Kampong Chhnang': 'កំពង់ឆ្នាំង',
  'Kampong Speu': 'កំពង់ស្ពឺ',
  'Kampong Thom': 'កំពង់ធំ',
  Kampot: 'កំពត',
  Kandal: 'កណ្ដាល',
  Kep: 'កែប',
  'Koh Kong': 'កោះកុង',
  Kratie: 'ក្រចេះ',
  Mondulkiri: 'មណ្ឌលគិរី',
  'Oddar Meanchey': 'ឧត្ដរមានជ័យ',
  Pailin: 'ប៉ៃលិន',
  'Phnom Penh': 'ភ្នំពេញ',
  'Preah Sihanouk': 'ព្រះសីហនុ',
  'Preah Vihear': 'ព្រះវិហារ',
  'Prey Veng': 'ព្រៃវែង',
  Pursat: 'ពោធិ៍សាត់',
  Ratanakiri: 'រតនគិរី',
  'Siem Reap': 'សៀមរាប',
  'Stung Treng': 'ស្ទឹងត្រែង',
  'Svay Rieng': 'ស្វាយរៀង',
  Takeo: 'តាកែវ',
  'Tboung Khmum': 'ត្បូងឃ្មុំ',
}

const strip = (value) => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim()

/** Province name in the visitor's language. The database spells some with accents (Kratié, Takéo). */
export const provinceName = (province, locale) =>
  locale === 'kh' ? PROVINCE_KH_NAMES[strip(province)] || province : province
