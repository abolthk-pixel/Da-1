import { lazy, Suspense } from 'react';
import { Routes, Route, Navigate } from 'react-router-dom';
import { ProtectedRoute } from './ProtectedRoute';
import { AppLayout } from '@/layouts/AppLayout';
import { Skeleton } from '@/components/ui/Skeleton';

// Every page is code-split so the initial bundle only ships Login + the
// shell — heavier pages (charts, tables) load on demand, which matters
// most on mobile connections.
const Login = lazy(() => import('@/pages/Login'));
const Dashboard = lazy(() => import('@/pages/Dashboard'));
const Students = lazy(() => import('@/pages/Students'));
const Teachers = lazy(() => import('@/pages/Teachers'));
const Classes = lazy(() => import('@/pages/Classes'));
const Subjects = lazy(() => import('@/pages/Subjects'));
const Grades = lazy(() => import('@/pages/Grades'));
const Attendance = lazy(() => import('@/pages/Attendance'));
const Assignments = lazy(() => import('@/pages/Assignments'));
const Communications = lazy(() => import('@/pages/Communications'));
const Messenger = lazy(() => import('@/pages/Messenger'));
const Notifications = lazy(() => import('@/pages/Notifications'));
const Reports = lazy(() => import('@/pages/Reports'));
const Settings = lazy(() => import('@/pages/Settings'));
const Exams = lazy(() => import('@/pages/Exams'));
const Finance = lazy(() => import('@/pages/Finance'));
const Articles = lazy(() => import('@/pages/Articles'));
const Gallery = lazy(() => import('@/pages/Gallery'));
const CalendarPage = lazy(() => import('@/pages/CalendarPage'));
const Files = lazy(() => import('@/pages/Files'));
const Achievements = lazy(() => import('@/pages/Achievements'));
const Library = lazy(() => import('@/pages/Library'));
const Transport = lazy(() => import('@/pages/Transport'));
const Parents = lazy(() => import('@/pages/Parents'));
const ChessHub = lazy(() => import('@/pages/chess/ChessHub'));
const ChessPlay = lazy(() => import('@/pages/chess/ChessPlay'));
const ChessHistory = lazy(() => import('@/pages/chess/ChessHistory'));
const ChessLeaderboard = lazy(() => import('@/pages/chess/ChessLeaderboard'));
const ChessAchievements = lazy(() => import('@/pages/chess/ChessAchievements'));
const ChessProfile = lazy(() => import('@/pages/chess/ChessProfile'));
const ChessReplay = lazy(() => import('@/pages/chess/ChessReplay'));
const NotFound = lazy(() => import('@/pages/NotFound'));

function PageFallback() {
  return (
    <div className="p-6 space-y-4">
      <Skeleton className="h-8 w-48" />
      <Skeleton className="h-64 w-full rounded-2xl" />
    </div>
  );
}

export function AppRouter() {
  return (
    <Suspense fallback={<PageFallback />}>
      <Routes>
        <Route path="/login" element={<Login />} />

        <Route element={<ProtectedRoute><AppLayout /></ProtectedRoute>}>
          <Route path="/dashboard" element={<ProtectedRoute navKey="dashboard"><Dashboard /></ProtectedRoute>} />
          <Route path="/students" element={<ProtectedRoute navKey="students"><Students /></ProtectedRoute>} />
          <Route path="/teachers" element={<ProtectedRoute navKey="teachers"><Teachers /></ProtectedRoute>} />
          <Route path="/classes" element={<ProtectedRoute navKey="classes"><Classes /></ProtectedRoute>} />
          <Route path="/subjects" element={<ProtectedRoute navKey="subjects"><Subjects /></ProtectedRoute>} />
          <Route path="/grades" element={<ProtectedRoute navKey="grades"><Grades /></ProtectedRoute>} />
          <Route path="/attendance" element={<ProtectedRoute navKey="attendance"><Attendance /></ProtectedRoute>} />
          <Route path="/assignments" element={<ProtectedRoute navKey="assignments"><Assignments /></ProtectedRoute>} />
          <Route path="/communications" element={<ProtectedRoute navKey="communications"><Communications /></ProtectedRoute>} />
          <Route path="/messenger" element={<ProtectedRoute navKey="communications"><Messenger /></ProtectedRoute>} />
          <Route path="/notifications" element={<ProtectedRoute navKey="notifications"><Notifications /></ProtectedRoute>} />
          <Route path="/reports" element={<ProtectedRoute navKey="reports"><Reports /></ProtectedRoute>} />
          <Route path="/settings" element={<ProtectedRoute navKey="settings"><Settings /></ProtectedRoute>} />
          <Route path="/exams" element={<ProtectedRoute navKey="exams"><Exams /></ProtectedRoute>} />
          <Route path="/finance" element={<ProtectedRoute navKey="finance"><Finance /></ProtectedRoute>} />
          <Route path="/articles" element={<ProtectedRoute navKey="articles"><Articles /></ProtectedRoute>} />
          <Route path="/gallery" element={<ProtectedRoute navKey="gallery"><Gallery /></ProtectedRoute>} />
          <Route path="/calendar" element={<ProtectedRoute navKey="calendar"><CalendarPage /></ProtectedRoute>} />
          <Route path="/files" element={<ProtectedRoute navKey="files"><Files /></ProtectedRoute>} />
          <Route path="/achievements" element={<ProtectedRoute navKey="achievements"><Achievements /></ProtectedRoute>} />
          <Route path="/library" element={<ProtectedRoute navKey="library"><Library /></ProtectedRoute>} />
          <Route path="/transport" element={<ProtectedRoute navKey="transport"><Transport /></ProtectedRoute>} />
          <Route path="/parents" element={<ProtectedRoute navKey="parents"><Parents /></ProtectedRoute>} />
          <Route path="/games" element={<ProtectedRoute navKey="chess"><ChessHub /></ProtectedRoute>} />
          <Route path="/games/chess" element={<ProtectedRoute navKey="chess"><ChessPlay /></ProtectedRoute>} />
          <Route path="/games/chess/history" element={<ProtectedRoute navKey="chess"><ChessHistory /></ProtectedRoute>} />
          <Route path="/games/chess/leaderboard" element={<ProtectedRoute navKey="chess"><ChessLeaderboard /></ProtectedRoute>} />
          <Route path="/games/chess/achievements" element={<ProtectedRoute navKey="chess"><ChessAchievements /></ProtectedRoute>} />
          <Route path="/games/chess/profile" element={<ProtectedRoute navKey="chess"><ChessProfile /></ProtectedRoute>} />
          <Route path="/games/chess/replay/:id" element={<ProtectedRoute navKey="chess"><ChessReplay /></ProtectedRoute>} />
        </Route>

        <Route path="/" element={<Navigate to="/dashboard" replace />} />
        <Route path="*" element={<NotFound />} />
      </Routes>
    </Suspense>
  );
}
