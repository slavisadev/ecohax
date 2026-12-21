import { Navigate, Route, Routes } from 'react-router'
import { AppShell, PlainShell } from './components/Layout'
import { GoogleRegister, Login, Register } from './pages/Auth'
import Badges from './pages/Badges'
import Business from './pages/Business'
import BusinessDemo from './pages/BusinessDemo'
import ChallengeDetail from './pages/ChallengeDetail'
import Community, { NewTopic, PostDetail, TopicPage } from './pages/Community'
import GuestWelcome from './pages/GuestWelcome'
import Home from './pages/Home'
import { Welcome } from './pages/Landing'
import Notifications from './pages/Notifications'
import Onboarding from './pages/Onboarding'
import Premium from './pages/Premium'
import MyProfile, { CharacterEditor, History, JournalPage, MyJournals, Settings, UserProfile } from './pages/Profile'
import Quests from './pages/Quests'
import { ActionLog, AdminShell, BusinessAdmin, ReportQueue, ReviewQueue, SubscriptionAdmin, UserAdmin } from './pages/admin/Admin'
import { ChallengeEditor, ChallengeList } from './pages/admin/ChallengeAdmin'

export default function App() {
  return (
    <Routes>
      <Route element={<PlainShell />}>
        <Route path="/welcome" element={<Welcome />} />
        <Route path="/login" element={<Login />} />
        <Route path="/register" element={<Register />} />
        <Route path="/register/google" element={<GoogleRegister />} />
        <Route path="/onboarding" element={<Onboarding />} />
        <Route path="/guest-welcome" element={<GuestWelcome />} />
        <Route path="/business" element={<Business />} />
        <Route path="/business/demo" element={<BusinessDemo />} />
      </Route>
      <Route element={<AppShell />}>
        <Route index element={<Home />} />
        <Route path="quests" element={<Quests />} />
        <Route path="challenges/:id" element={<ChallengeDetail />} />
        <Route path="history" element={<History />} />
        <Route path="community" element={<Community />} />
        <Route path="posts/:id" element={<PostDetail />} />
        <Route path="discussions/new" element={<NewTopic />} />
        <Route path="discussions/:id" element={<TopicPage />} />
        <Route path="journals/:id" element={<JournalPage />} />
        <Route path="u/:username" element={<UserProfile />} />
        <Route path="badges" element={<Badges />} />
        <Route path="profile" element={<MyProfile />} />
        <Route path="profile/character" element={<CharacterEditor />} />
        <Route path="profile/settings" element={<Settings />} />
        <Route path="profile/journals" element={<MyJournals />} />
        <Route path="notifications" element={<Notifications />} />
        <Route path="premium" element={<Premium />} />
        <Route path="admin" element={<AdminShell />}>
          <Route index element={<Navigate to="reviews" replace />} />
          <Route path="reviews" element={<ReviewQueue />} />
          <Route path="reports" element={<ReportQueue />} />
          <Route path="actions" element={<ActionLog />} />
          <Route path="challenges" element={<ChallengeList />} />
          <Route path="challenges/:id" element={<ChallengeEditor />} />
          <Route path="users" element={<UserAdmin />} />
          <Route path="subscriptions" element={<SubscriptionAdmin />} />
          <Route path="business" element={<BusinessAdmin />} />
        </Route>
        <Route path="*" element={<Navigate to="/" replace />} />
      </Route>
    </Routes>
  )
}
