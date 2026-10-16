import { api, post } from './api'
import type { Media } from './types'

const MAX_EDGE = 1600

/** Downscales a photo to a JPEG in the browser so uploads stay small; the server re-encodes again and strips metadata. */
export async function downscale(file: File): Promise<Blob> {
  const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
  const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height))
  const w = Math.round(bitmap.width * scale)
  const h = Math.round(bitmap.height * scale)
  const canvas = document.createElement('canvas')
  canvas.width = w
  canvas.height = h
  canvas.getContext('2d')!.drawImage(bitmap, 0, 0, w, h)
  bitmap.close()
  return new Promise((resolve, reject) =>
    canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Could not process that image'))), 'image/jpeg', 0.85),
  )
}

export async function uploadPhoto(file: File, purpose: 'EVIDENCE' | 'POST'): Promise<Media> {
  if (!file.type.startsWith('image/')) throw new Error('Please choose a photo')
  const blob = await downscale(file)
  const intent = await post<{ mediaId: number; uploadUrl: string; maxBytes: number }>('/media/upload-intents', {
    purpose,
    contentType: 'image/jpeg',
    size: blob.size,
  })
  await api(intent.uploadUrl.replace(/^\/api\/v1/, ''), {
    method: 'PUT',
    raw: blob,
    headers: { 'Content-Type': 'image/jpeg' },
  })
  return post<Media>(`/media/${intent.mediaId}/finalize`)
}
