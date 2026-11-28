import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { STORAGE_KEYS } from '@/lib/constants';

export type Theme = 'light' | 'dark';
export type Density = 'comfortable' | 'compact';

interface ThemeContextValue {
  theme: Theme;
  /** Always equal to `theme`: kept so consumers that predate the two-state toggle keep working. */
  resolved: Theme;
  setTheme: (theme: Theme) => void;
  toggleTheme: () => void;
  density: Density;
  setDensity: (density: Density) => void;
}

const ThemeContext = createContext<ThemeContextValue | null>(null);

/** Colours of the browser chrome (mobile address bar) per theme; mirrors the header gradient. */
const THEME_COLORS: Record<Theme, string> = { dark: '#0b1030', light: '#1a3691' };
const REDUCED_MOTION_QUERY = '(prefers-reduced-motion: reduce)';

function read<T extends string>(key: string, allowed: readonly T[], fallback: T): T {
  try {
    const value = localStorage.getItem(key);
    return allowed.includes(value as T) ? (value as T) : fallback;
  } catch {
    return fallback; // storage can throw in private windows
  }
}

function write(key: string, value: string): void {
  try {
    localStorage.setItem(key, value);
  } catch {
    // Non-persistent is fine: the choice still applies to this session.
  }
}

/** Dark is the house look, not a mirror of the OS: only an explicit 'light' opts out (a leftover 'system' means dark). */
function readTheme(): Theme {
  return read<Theme>(STORAGE_KEYS.theme, ['light', 'dark'], 'dark');
}

/** Writes the theme to <html>. Idempotent (toggle with force, plain assignments), so running it twice is harmless. */
function paintTheme(theme: Theme): void {
  const root = document.documentElement;
  root.classList.toggle('dark', theme === 'dark');
  root.style.colorScheme = theme; // native controls and scrollbars follow the theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', THEME_COLORS[theme]);
}

/**
 * Runs `update` (a synchronous DOM + state change) inside a view transition so the new theme is revealed as a curtain
 * (see `theme-wipe-down` in globals.css). `html.theme-switching` switches every CSS transition off for the duration:
 * otherwise colours that are still fading would leak into the snapshots the browser cross-fades between.
 * Without the API, or with reduced motion requested, the change is applied instantly.
 */
function runThemeChange(update: () => void): void {
  const root = document.documentElement;
  const animate = 'startViewTransition' in document && !window.matchMedia?.(REDUCED_MOTION_QUERY).matches;
  root.classList.add('theme-switching');
  const done = () => root.classList.remove('theme-switching');
  if (!animate) {
    update();
    // Two frames: the class must outlive the style recalculation that applies the new colours.
    window.requestAnimationFrame(() => window.requestAnimationFrame(done));
    return;
  }
  document.startViewTransition(update).finished.then(done, done);
}

export function ThemeProvider({ children }: { children: ReactNode }) {
  const [theme, setThemeState] = useState<Theme>(readTheme);
  const [density, setDensityState] = useState<Density>(() =>
    read(STORAGE_KEYS.density, ['comfortable', 'compact'], 'comfortable'),
  );

  // Mirrors state to <html> for the initial render and for changes that bypass the view transition path.
  useEffect(() => paintTheme(theme), [theme]);

  useEffect(() => {
    if (density === 'compact') document.documentElement.dataset.density = 'compact';
    else delete document.documentElement.dataset.density;
  }, [density]);

  const setTheme = useCallback(
    (next: Theme) => {
      if (next === theme) return;
      write(STORAGE_KEYS.theme, next);
      runThemeChange(() => {
        paintTheme(next); // the snapshot is taken right after this callback, so the DOM must already be final
        flushSync(() => setThemeState(next));
      });
    },
    [theme],
  );
  const toggleTheme = useCallback(() => setTheme(theme === 'dark' ? 'light' : 'dark'), [setTheme, theme]);
  const setDensity = useCallback((next: Density) => {
    setDensityState(next);
    write(STORAGE_KEYS.density, next);
  }, []);

  const value = useMemo(
    () => ({ theme, resolved: theme, setTheme, toggleTheme, density, setDensity }),
    [theme, setTheme, toggleTheme, density, setDensity],
  );
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

// eslint-disable-next-line react-refresh/only-export-components
export function useTheme(): ThemeContextValue {
  const context = useContext(ThemeContext);
  if (!context) throw new Error('useTheme must be used inside <ThemeProvider>');
  return context;
}
