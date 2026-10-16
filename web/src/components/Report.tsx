import { useState } from 'react'
import { post } from '../lib/api'
import { REPORT_REASONS } from '../lib/format'
import { Modal, useToast } from './ui'

export type ReportTarget = { type: 'POST' | 'COMMENT' | 'TOPIC' | 'REPLY' | 'USER'; id: number }

export function ReportDialog({ target, onClose }: { target: ReportTarget | null; onClose: () => void }) {
  const [reason, setReason] = useState('SPAM')
  const [details, setDetails] = useState('')
  const [busy, setBusy] = useState(false)
  const toast = useToast()

  async function submit() {
    if (!target) return
    setBusy(true)
    try {
      await post('/reports', { targetType: target.type, targetId: target.id, reason, details: details.trim() || undefined })
      toast.ok('Thanks. A moderator will take a look.')
      onClose()
    } catch (e) {
      toast.error(e)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={!!target} onClose={onClose} title="Report content">
      <div className="flex flex-wrap gap-2">
        {REPORT_REASONS.map((r) => (
          <button key={r} className={reason === r ? 'chip-active' : 'chip'} onClick={() => setReason(r)}>
            {r.charAt(0) + r.slice(1).toLowerCase()}
          </button>
        ))}
      </div>
      <label className="label mt-3" htmlFor="report-details">
        Details (optional)
      </label>
      <textarea id="report-details" className="input" rows={3} maxLength={500} value={details} onChange={(e) => setDetails(e.target.value)} />
      <div className="mt-4 flex gap-2">
        <button className="btn-ghost flex-1" onClick={onClose}>
          Cancel
        </button>
        <button className="btn-danger flex-1" onClick={submit} disabled={busy}>
          Report
        </button>
      </div>
    </Modal>
  )
}

/** A small "⋯" menu with owner/reader actions. */
export function MoreMenu({ items }: { items: { label: string; onClick: () => void; danger?: boolean }[] }) {
  const [open, setOpen] = useState(false)
  if (!items.length) return null
  return (
    <div className="relative">
      <button className="rounded-full px-2 py-1 text-lg leading-none text-charcoal/60 hover:bg-black/5" aria-label="More actions" onClick={() => setOpen((o) => !o)}>
        ⋯
      </button>
      {open && (
        <>
          <div className="fixed inset-0 z-10" onClick={() => setOpen(false)} />
          <div className="absolute right-0 z-20 mt-1 min-w-36 overflow-hidden rounded-xl border border-stone bg-white shadow-lg">
            {items.map((i) => (
              <button
                key={i.label}
                className={`block w-full px-4 py-2.5 text-left text-sm font-semibold hover:bg-parchment ${i.danger ? 'text-danger' : ''}`}
                onClick={() => {
                  setOpen(false)
                  i.onClick()
                }}
              >
                {i.label}
              </button>
            ))}
          </div>
        </>
      )}
    </div>
  )
}
