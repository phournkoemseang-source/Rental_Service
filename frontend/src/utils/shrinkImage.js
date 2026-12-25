// Phone photos are often 3-10 MB, more than the server accepts. Make them
// smaller in the browser so owners never have to think about file size.
const SMALL_ENOUGH = 1024 * 1024

export async function shrinkImage(file, maxSide = 1600) {
  if (!file || !String(file.type || '').startsWith('image/')) throw new Error('not-an-image')

  const url = URL.createObjectURL(file)
  try {
    const img = new Image()
    img.src = url
    await img.decode()

    const scale = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight))
    const webSafe = ['image/jpeg', 'image/png', 'image/webp'].includes(file.type)
    if (webSafe && file.size <= SMALL_ENOUGH) return file

    const canvas = document.createElement('canvas')
    canvas.width = Math.round(img.naturalWidth * scale)
    canvas.height = Math.round(img.naturalHeight * scale)
    const ctx = canvas.getContext('2d')
    ctx.fillStyle = '#fff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height)

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85))
    if (!blob) throw new Error('shrink-failed')
    return new File([blob], 'photo.jpg', { type: 'image/jpeg' })
  } finally {
    URL.revokeObjectURL(url)
  }
}
