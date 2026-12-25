// The public lists from the last visit, shown at once while fresh ones load.
const MAX_AGE = 24 * 60 * 60 * 1000

export const readSavedList = (name) => {
  try {
    const saved = JSON.parse(localStorage.getItem(`saved_${name}`))
    return Array.isArray(saved?.items) && Date.now() - saved.at < MAX_AGE ? saved.items : null
  } catch {
    return null
  }
}

export const saveList = (name, items) => {
  try {
    localStorage.setItem(`saved_${name}`, JSON.stringify({ at: Date.now(), items }))
  } catch {
    // Storage is full or blocked: the next visit simply loads normally.
  }
}
