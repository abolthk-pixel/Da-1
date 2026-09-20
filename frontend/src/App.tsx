import { BrowserRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { Provider } from 'react-redux';
import { store } from '@/store/store';
import { ToastProvider } from '@/components/ui/Toast';
import { AppRouter } from '@/routes/AppRouter';
import { useEffect } from 'react';
import { useAppSelector } from '@/store/hooks';
import { useRealtimeNotifications } from '@/hooks/useRealtimeNotifications';
import { useChessRealtime } from '@/hooks/useChessRealtime';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      staleTime: 30_000, // avoid refetching the same data on every tab focus
      refetchOnWindowFocus: false,
    },
  },
});

function ThemeSync() {
  const theme = useAppSelector((s) => s.ui.theme);
  useEffect(() => {
    document.documentElement.classList.toggle('dark', theme === 'dark');
  }, [theme]);
  return null;
}

// Listens for real-time notification pushes over Socket.io and refreshes
// the notifications query cache — mounted once for the whole app.
function RealtimeNotificationsBridge() {
  useRealtimeNotifications();
  useChessRealtime();
  return null;
}

export default function App() {
  return (
    <Provider store={store}>
      <QueryClientProvider client={queryClient}>
        <ToastProvider>
          <BrowserRouter>
            <ThemeSync />
            <RealtimeNotificationsBridge />
            <AppRouter />
          </BrowserRouter>
        </ToastProvider>
      </QueryClientProvider>
    </Provider>
  );
}
