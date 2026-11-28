import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ThemeProvider, useTheme } from '../use-theme';

const root = document.documentElement;

function Probe() {
  const { theme, resolved, setTheme, toggleTheme } = useTheme();
  return (
    <>
      <output data-testid="state">{`${theme}/${resolved}`}</output>
      <button onClick={toggleTheme}>toggle</button>
      <button onClick={() => setTheme('dark')}>set dark</button>
    </>
  );
}

const renderProbe = () =>
  render(
    <ThemeProvider>
      <Probe />
    </ThemeProvider>,
  );

function mockReducedMotion(reduce: boolean) {
  vi.spyOn(window, 'matchMedia').mockImplementation(
    (query) => ({ matches: reduce && query.includes('reduce'), media: query }) as MediaQueryList,
  );
}

afterEach(async () => {
  await waitFor(() => expect(root).not.toHaveClass('theme-switching')); // frames of an earlier switch must not leak into the next test
  vi.restoreAllMocks();
  Reflect.deleteProperty(document, 'startViewTransition');
  root.style.colorScheme = '';
  root.classList.remove('theme-switching');
  document.head.querySelector('meta[name="theme-color"]')?.remove();
});

describe('theme model', () => {
  it('is dark with empty storage', () => {
    renderProbe();
    expect(screen.getByTestId('state')).toHaveTextContent('dark/dark');
    expect(root).toHaveClass('dark');
    expect(root.style.colorScheme).toBe('dark');
  });

  it.each(['system', 'garbage', ''])('treats a stored %j as dark', (stored) => {
    localStorage.setItem('tf-theme', stored);
    renderProbe();
    expect(screen.getByTestId('state')).toHaveTextContent('dark/dark');
  });

  it('honours an explicit stored light', () => {
    localStorage.setItem('tf-theme', 'light');
    renderProbe();
    expect(screen.getByTestId('state')).toHaveTextContent('light/light');
    expect(root).not.toHaveClass('dark');
    expect(root.style.colorScheme).toBe('light');
  });

  it('falls back to dark when storage throws', () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    renderProbe();
    expect(screen.getByTestId('state')).toHaveTextContent('dark/dark');
  });

  it('keeps the theme-color meta in step with the theme', async () => {
    const meta = document.createElement('meta');
    meta.name = 'theme-color';
    document.head.append(meta);
    renderProbe();
    const dark = meta.content;
    await userEvent.click(screen.getByText('toggle'));
    expect(meta.content).not.toBe(dark);
  });
});

describe('switching without the View Transitions API', () => {
  it('flips the class, color-scheme and storage, and ignores a no-op', async () => {
    renderProbe();
    await userEvent.click(screen.getByText('toggle'));
    expect(screen.getByTestId('state')).toHaveTextContent('light/light');
    expect(root).not.toHaveClass('dark');
    expect(root.style.colorScheme).toBe('light');
    expect(localStorage.getItem('tf-theme')).toBe('light');
    await userEvent.click(screen.getByText('toggle'));
    expect(root).toHaveClass('dark');
    expect(localStorage.getItem('tf-theme')).toBe('dark');

    const setItem = vi.spyOn(Storage.prototype, 'setItem');
    await userEvent.click(screen.getByText('set dark')); // already dark
    expect(setItem).not.toHaveBeenCalled();
  });

  it('adds theme-switching for two frames, then removes it', async () => {
    const frames: FrameRequestCallback[] = [];
    vi.spyOn(window, 'requestAnimationFrame').mockImplementation((cb) => frames.push(cb));
    renderProbe();
    await userEvent.click(screen.getByText('toggle'));
    expect(root).toHaveClass('theme-switching');
    act(() => frames.shift()?.(0));
    expect(root).toHaveClass('theme-switching');
    act(() => frames.shift()?.(0));
    expect(root).not.toHaveClass('theme-switching');
  });
});

describe('switching with the View Transitions API', () => {
  function stubTransition() {
    let update: () => void = () => undefined;
    let finish: () => void = () => undefined;
    const finished = new Promise<void>((resolve) => (finish = resolve));
    const start = vi.fn((callback: () => void) => {
      update = callback;
      return { finished };
    });
    Object.defineProperty(document, 'startViewTransition', { value: start, configurable: true });
    return { start, run: () => act(() => update()), finish: () => act(async () => finish()) };
  }

  it('does the DOM update inside the transition callback and clears theme-switching when it finishes', async () => {
    const transition = stubTransition();
    renderProbe();
    await userEvent.click(screen.getByText('toggle'));

    expect(transition.start).toHaveBeenCalledOnce();
    expect(root).toHaveClass('theme-switching');
    expect(root).toHaveClass('dark'); // nothing changes until the browser has taken its "before" snapshot

    transition.run();
    expect(root).not.toHaveClass('dark');
    expect(root.style.colorScheme).toBe('light');
    expect(screen.getByTestId('state')).toHaveTextContent('light/light');

    await transition.finish();
    expect(root).not.toHaveClass('theme-switching');
  });

  it('is not used when reduced motion is requested', async () => {
    const transition = stubTransition();
    mockReducedMotion(true);
    renderProbe();
    await userEvent.click(screen.getByText('toggle'));
    expect(transition.start).not.toHaveBeenCalled();
    expect(root).not.toHaveClass('dark');
  });

  it('is not used for a no-op change', async () => {
    const transition = stubTransition();
    renderProbe();
    await userEvent.click(screen.getByText('set dark'));
    expect(transition.start).not.toHaveBeenCalled();
  });
});
