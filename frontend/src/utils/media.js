// Image/video ke aam tamam formats accept hain, backend bhi yehi list rakhta hai.
export const IMAGE_ACCEPT = 'image/jpeg,image/png,image/webp,image/gif,image/bmp,image/svg+xml,image/avif,image/heic,image/heif,image/tiff,.jpg,.jpeg,.png,.webp,.gif,.bmp,.svg,.avif,.heic,.heif,.tif,.tiff'
export const VIDEO_ACCEPT = 'video/mp4,video/quicktime,video/webm,video/x-msvideo,video/x-matroska,video/x-m4v,video/3gpp,video/x-ms-wmv,video/x-flv,.mp4,.mov,.webm,.avi,.mkv,.m4v,.3gp,.wmv,.flv'

const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg', 'avif', 'heic', 'heif', 'tif', 'tiff']
const VIDEO_EXTENSIONS = ['mp4', 'mov', 'webm', 'avi', 'mkv', 'm4v', '3gp', 'wmv', 'flv', 'mpg', 'mpeg']
const BROWSER_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg', 'avif']
const BROWSER_VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'm4v']

function extensionOf(name) {
  return String(name || '').split('.').pop()?.toLowerCase() || ''
}

export function isImageFile(file) {
  if (!file) return false
  if (file.type?.startsWith('image/')) return true
  // Kuch phone HEIC par type khali bhejte hain, extension se pehchano.
  return IMAGE_EXTENSIONS.includes(extensionOf(file.name))
}

export function isVideoFile(file) {
  if (!file) return false
  if (file.type?.startsWith('video/')) return true
  return VIDEO_EXTENSIONS.includes(extensionOf(file.name))
}

export function urlExtension(url) {
  return extensionOf(String(url || '').split(/[?#]/)[0])
}

export function browserCanShowImage(url) {
  return BROWSER_IMAGE_EXTENSIONS.includes(urlExtension(url))
}

export function browserCanPlayVideo(url) {
  return BROWSER_VIDEO_EXTENSIONS.includes(urlExtension(url))
}
