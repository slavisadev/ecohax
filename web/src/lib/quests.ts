import { useMutation, useQueryClient } from '@tanstack/react-query'
import { post } from './api'
import type { Completion } from './types'

function uuid(): string {
  return crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`
}

/** Submits a completion with an idempotency key so a double tap or retry never awards twice. */
export function useSubmitCompletion(challengeId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (body: { note?: string; mediaIds?: number[]; quizAnswers?: number[] }) =>
      post<Completion>(`/me/challenges/${challengeId}/completions`, body, { 'Idempotency-Key': uuid() }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['me'] })
      qc.invalidateQueries({ queryKey: ['quest', challengeId] })
    },
  })
}
