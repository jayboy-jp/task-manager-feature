import { useQueryClient } from '@tanstack/react-query';
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from 'react';
import { api, refreshSession, setAccessToken, setSessionLostHandler } from '@/lib/api-client';
import type { AuthSession, User } from '@/lib/types';

export type AuthStatus = 'loading' | 'authenticated' | 'unauthenticated';

export interface AuthContextValue {
  user: User | null;
  status: AuthStatus;
  isAdmin: boolean;
  /** True when the refresh token was rejected mid-session (drives the "Your session has ended" dialog). */
  sessionExpired: boolean;
  dismissSessionExpired: () => void;
  login: (email: string, password: string) => Promise<void>;
  register: (input: { name: string; email: string; password: string }) => Promise<void>;
  logout: () => Promise<void>;
  logoutAll: () => Promise<void>;
  refreshUser: () => Promise<void>;
  setUser: (user: User) => void;
  /** Adopts a token session returned by the API (login, register, password change). */
  adoptSession: (session: AuthSession) => void;
}

const AuthContext = createContext<AuthContextValue | null>(null);

const CHANNEL = 'tf-auth';

interface AuthProviderProps {
  children: ReactNode;
  /**
   * Tests and Storybook-style callers inject the session. `undefined` (production) restores it from the refresh
   * cookie on boot; `null` means "signed out" and `User` "signed in", both without any network call.
   */
  initialUser?: User | null;
}

export function AuthProvider({ children, initialUser }: AuthProviderProps) {
  const queryClient = useQueryClient();
  const injected = initialUser !== undefined;
  const [user, setUserState] = useState<User | null>(initialUser ?? null);
  const [status, setStatus] = useState<AuthStatus>(
    injected ? (initialUser ? 'authenticated' : 'unauthenticated') : 'loading',
  );
  const [sessionExpired, setSessionExpired] = useState(false);
  const channel = useRef<BroadcastChannel | null>(null);

  const clearSession = useCallback(() => {
    setAccessToken(null);
    setUserState(null);
    setStatus('unauthenticated');
    queryClient.clear();
  }, [queryClient]);

  const adoptSession = useCallback((session: AuthSession) => {
    setAccessToken(session.access_token);
    setUserState(session.user);
    setStatus('authenticated');
    setSessionExpired(false);
  }, []);

  // Session restore on boot. The shared promise inside refreshSession() makes StrictMode's double effect harmless.
  useEffect(() => {
    if (injected) return;
    let active = true;
    refreshSession()
      .then((session) => active && adoptSession(session))
      // 401 token_missing is simply "signed out": no error shown. Any other failure also lands on the login page.
      .catch(() => active && clearSession());
    return () => {
      active = false;
    };
  }, [injected, adoptSession, clearSession]);

  // The api client reports an unrecoverable 401 here.
  useEffect(() => {
    setSessionLostHandler(() => {
      clearSession();
      setSessionExpired(true);
    });
    return () => setSessionLostHandler(() => undefined);
  }, [clearSession]);

  // Signing out in one tab signs out the others at once.
  useEffect(() => {
    if (typeof BroadcastChannel === 'undefined') return;
    const bc = new BroadcastChannel(CHANNEL);
    channel.current = bc;
    bc.onmessage = (event: MessageEvent<string>) => {
      if (event.data === 'logout') clearSession();
    };
    return () => {
      bc.close();
      channel.current = null;
    };
  }, [clearSession]);

  const login = useCallback(
    async (email: string, password: string) => {
      const { data } = await api.post<AuthSession>('/auth/login', { email, password });
      adoptSession(data);
    },
    [adoptSession],
  );

  const register = useCallback(
    async (input: { name: string; email: string; password: string }) => {
      const { data } = await api.post<AuthSession>('/auth/register', input);
      adoptSession(data);
    },
    [adoptSession],
  );

  const signOut = useCallback(
    async (path: '/auth/logout' | '/auth/logout-all') => {
      try {
        await api.post(path);
      } catch {
        // The local session is dropped regardless of the result (the cookie may already be gone).
      }
      clearSession();
      channel.current?.postMessage('logout');
    },
    [clearSession],
  );

  const logout = useCallback(() => signOut('/auth/logout'), [signOut]);
  const logoutAll = useCallback(() => signOut('/auth/logout-all'), [signOut]);

  const refreshUser = useCallback(async () => {
    const { data } = await api.get<User>('/auth/me');
    setUserState(data);
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      status,
      isAdmin: user?.role === 'admin',
      sessionExpired,
      dismissSessionExpired: () => setSessionExpired(false),
      login,
      register,
      logout,
      logoutAll,
      refreshUser,
      setUser: setUserState,
      adoptSession,
    }),
    [user, status, sessionExpired, login, register, logout, logoutAll, refreshUser, adoptSession],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside <AuthProvider>');
  return context;
}
