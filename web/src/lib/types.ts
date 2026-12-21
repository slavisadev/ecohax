// Mirrors of the backend's JSON records.

export type Role = 'USER' | 'MODERATOR' | 'ADMIN'

export type SessionUser = { id: number; username: string; role: Role }

export type Profile = {
  email: string
  username: string
  displayName: string
  bio: string | null
  country: string | null
  locale: string | null
  timezone: string
  visibility: 'PUBLIC' | 'PRIVATE'
  lifestyle: Record<string, unknown>
  starterCategories: string[]
  onboarded: boolean
  role: Role
  hasPassword?: boolean
  premium?: boolean
  /** A throwaway account of the guest preview. */
  guest?: boolean
}

export type Branch = { id: number; slug: string; name: string; description: string; sortOrder: number }
export type Category = {
  id: number
  slug: string
  name: string
  description: string
  icon: string
  color: string
  active: boolean
  branches: Branch[]
}

export type ChallengeType = 'ONE_TIME' | 'DAILY' | 'WEEKLY' | 'MILESTONE' | 'LEARNING' | 'PROJECT'
export type Policy = 'SELF' | 'PHOTO_OPTIONAL' | 'EVIDENCE_REQUIRED'
export type Step = { id: number; title: string; position: number }
export type QuizQuestion = { q: string; options: string[]; answer?: number }

export type Challenge = {
  id: number
  slug: string
  categoryId: number
  categorySlug: string
  branchId: number
  title: string
  summary: string
  description: string
  type: ChallengeType
  difficulty: string
  xpReward: number
  verificationPolicy: Policy
  minLevel: number
  targetCount: number
  unit: string | null
  quiz: QuizQuestion[] | null
  localNote: string | null
  starter: boolean
  version: number
  steps: Step[]
  prerequisiteIds: number[]
  status?: string
}

export type ChallengeBrief = {
  id: number
  slug: string
  title: string
  categoryId: number
  categorySlug: string
  type: ChallengeType
  difficulty: string
  xpReward: number
}

export type Quest = {
  userChallengeId: number
  challenge: Challenge
  status: 'ACTIVE' | 'COMPLETED' | 'ABANDONED'
  startedAt: string
  periodKey: string
  progress: number
  target: number
  loggedDates: string[]
  stepsDone: number[]
  periodCompletionStatus: CompletionStatus | null
  periodCompletionId: number | null
  streak: number
  canSubmit: boolean
  blockedReason: string | null
}

export type CompletionStatus = 'PENDING_REVIEW' | 'APPROVED' | 'REJECTED' | 'REVERSED'
export type Media = { id: number; url: string; thumbUrl: string; width: number; height: number }

export type Achievement = {
  id: number
  code: string
  name: string
  description: string
  family: string
  icon: string
  rewardAssetId: number | null
  awardedAt: string | null
  showcasePosition: number | null
}

export type AwardResult = {
  awarded: boolean
  xp: number
  totalXp: number
  previousLevel: number
  level: number
  tier: string | null
  previousCategoryLevel: number
  categoryLevel: number
  achievements: Achievement[]
  rewardAssetIds: number[]
}

export type Completion = {
  id: number
  challengeId: number
  challengeTitle: string
  periodKey: string
  status: CompletionStatus
  xpReward: number
  note: string | null
  submittedAt: string
  approvedAt: string | null
  evidence: Media[]
  award: AwardResult | null
}

/** The Creekside grove: six habits, each done once any of its quests has an approved completion. */
export type GroveHabit = { key: string; challengeId: number | null; done: boolean }
export type Grove = { count: number; habits: GroveHabit[] }

export type CategoryProgress = {
  categoryId: number
  slug: string
  level: number
  totalXp: number
  levelStartXp: number
  nextLevelXp: number
  completions: number
}

export type Stats = {
  completionsTotal: number
  photoCompletions: number
  postsShared: number
  commentsWritten: number
  discussionPosts: number
  bestDailyStreak: number
  bestWeeklyStreak: number
}

export type Progression = {
  level: number
  tier: string
  totalXp: number
  levelStartXp: number
  nextLevelXp: number
  categories: CategoryProgress[]
  stats: Stats
}

export type Slot = 'BASE' | 'BACKGROUND' | 'COMPANION' | 'TITLE' | 'FRAME'
export type Asset = {
  id: number
  slot: Slot
  assetKey: string
  name: string
  description: string
  rarity: string
  unlockHint: string
  starter: boolean
}
export type Unlock = { asset: Asset; unlocked: boolean; unlockedAt: string | null }

export type Character = {
  userId: number
  name: string
  archetype: string
  level: number
  totalXp: number
  specializationCategoryId: number | null
  equipment: Partial<Record<Slot, string>>
  title: string | null
}

export type Author = { id: number; username: string; displayName: string; character: Character | null }
export type CategoryRef = { id: number; slug: string; name: string; icon: string; color: string }

export type Post = {
  id: number
  author: Author
  body: string | null
  visibility: string
  status: string
  category: CategoryRef | null
  challenge: ChallengeBrief | null
  xpEarned: number | null
  journal: { id: number; title: string } | null
  media: Media[]
  commentCount: number
  reactionCount: number
  myReaction: string | null
  createdAt: string
  mine: boolean
}

export type Comment = {
  id: number
  postId: number
  parentId: number | null
  author: Author
  body: string
  createdAt: string
  mine: boolean
}

export type Journal = {
  id: number
  owner: Author
  title: string
  description: string | null
  category: CategoryRef | null
  createdAt: string
  postCount: number
}

export type PublicProfile = {
  user: Author
  bio: string | null
  restricted: boolean
  premium?: boolean
  progression: Progression | null
  showcase: Achievement[]
  followers: number
  following: number
  posts: number
  isFollowing: boolean
  blockedByMe: boolean
  isMe: boolean
}

export type Page<T> = { items: T[]; nextCursor: number | null }

export type Topic = {
  id: number
  category: CategoryRef
  author: Author
  kind: 'QUESTION' | 'GUIDE' | 'EXPERIENCE' | 'LOCAL'
  title: string
  body: string
  challenge: ChallengeBrief | null
  replyCount: number
  lastActivityAt: string
  createdAt: string
  mine: boolean
}
export type Reply = {
  id: number
  topicId: number
  parentId: number | null
  author: Author
  body: string
  createdAt: string
  mine: boolean
}
export type TopicDetail = { topic: Topic; replies: Reply[] }

export type Notification = {
  id: number
  type: string
  payload: Record<string, unknown>
  createdAt: string
  read: boolean
}

export type UserSummary = { id: number; username: string; displayName: string; profileVisibility: string; active: boolean }

export type ReportGroup = {
  targetType: string
  targetId: number
  excerpt: string | null
  author: Author | null
  reportCount: number
  reasons: Record<string, number>
  details: string[]
  firstReportedAt: string
}

export type PendingReview = {
  completionId: number
  userId: number
  challenge: ChallengeBrief
  verificationPolicy: Policy
  submittedAt: string
  note: string | null
  evidence: Media[]
}

export type ModAction = {
  id: number
  moderator: Author | null
  targetType: string
  targetId: number
  action: string
  reason: string | null
  createdAt: string
}

export type AdminUser = {
  id: number
  username: string
  email: string
  displayName: string
  role: Role
  status: string
  createdAt: string
}

export type AdminSubscription = {
  id: number
  userId: number
  username: string
  plan: string
  env: 'sandbox' | 'live'
  paypalSubscriptionId: string
  status: 'APPROVAL_PENDING' | 'ACTIVE' | 'SUSPENDED' | 'CANCELLED' | 'EXPIRED'
  startedAt: string | null
  currentPeriodEnd: string | null
  cancelledAt: string | null
  createdAt: string
  totalPaidCents: number
  currency: string
}
