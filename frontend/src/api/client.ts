import axios from 'axios';
import { store } from '@/store/store';
import { logout, setAccessToken } from '@/store/authSlice';

// Default to same-origin '/api' (the Laravel backend serves both the built
// SPA and the JSON API from one origin). VITE_API_URL may override for dev
// setups that run a separate backend, but NOTE: setting it on the CLI inside
// Git Bash mangles leading-slash values into Windows paths ('/api' becomes
// 'C:/Program Files/Git/api') — use a .env.local file instead, never
// 'VITE_API_URL=/api npm run build'.
export const API_BASE_URL = import.meta.env.VITE_API_URL || '/api';

export const apiClient = axios.create({ baseURL: API_BASE_URL, timeout: 15000 });

apiClient.interceptors.request.use((config) => {
  const token = store.getState().auth.accessToken;
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

// On 401, try ONE silent refresh using the refresh token; if that also
// fails, force logout. Prevents infinite retry loops via the _retried flag.
let refreshing: Promise<string | null> | null = null;

apiClient.interceptors.response.use(
  (res) => res,
  async (error) => {
    const original = error.config;
    if (error.response?.status === 401 && !original._retried) {
      original._retried = true;
      const refreshToken = store.getState().auth.refreshToken;
      if (!refreshToken) {
        store.dispatch(logout());
        return Promise.reject(error);
      }
      try {
        if (!refreshing) {
          refreshing = axios
            .post(`${API_BASE_URL}/auth/refresh-token`, { refreshToken })
            .then((r) => {
              const newToken = r.data?.data?.accessToken as string;
              store.dispatch(setAccessToken(newToken));
              return newToken;
            })
            .finally(() => {
              refreshing = null;
            });
        }
        const newToken = await refreshing;
        if (newToken) {
          original.headers.Authorization = `Bearer ${newToken}`;
          return apiClient(original);
        }
      } catch {
        store.dispatch(logout());
      }
    }
    return Promise.reject(error);
  }
);
