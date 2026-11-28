import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { CustomCursor } from '../CustomCursor';

type Listener = (event: { matches: boolean }) => void;

let desktop: boolean;
let reduced: boolean;
let queryListeners: Listener[];
let frames: FrameRequestCallback[];

const cursor = () => screen.getByTestId('custom-cursor');
/** Runs the animation frame that is currently queued (each frame queues the next one). */
const runFrame = () => {
  const callback = frames.shift();
  if (!callback) throw new Error('no frame queued');
  act(() => callback(0));
};
const translateOf = () =>
  /translate3d\(([\d.]+)px, ([\d.]+)px/.exec(cursor().style.transform)?.slice(1).map(Number);

beforeEach(() => {
  desktop = true;
  reduced = false;
  queryListeners = [];
  frames = [];
  vi.stubGlobal('matchMedia', (query: string) => ({
    get matches() {
      return query.includes('reduced-motion') ? reduced : desktop;
    },
    media: query,
    addEventListener: (_: string, listener: Listener) =>
      query.includes('hover') && queryListeners.push(listener),
    removeEventListener: (_: string, listener: Listener) => {
      queryListeners = queryListeners.filter((item) => item !== listener);
    },
  }));
  vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) => frames.push(callback));
  vi.stubGlobal('cancelAnimationFrame', () => {
    frames = [];
  });
  document.elementFromPoint = vi.fn(() => null);
});
afterEach(() => vi.unstubAllGlobals());

describe('CustomCursor', () => {
  it('renders a decorative, hidden-until-moved ring', () => {
    render(<CustomCursor />);
    expect(cursor()).toHaveAttribute('aria-hidden', 'true');
    expect(cursor()).toHaveClass('opacity-0');
  });

  it('trails the pointer a share of the gap per frame', () => {
    render(<CustomCursor />);
    runFrame();
    const [startX = 0] = translateOf() ?? [];
    fireEvent.mouseMove(window, { clientX: startX + 100, clientY: 0 });
    expect(cursor()).toHaveClass('opacity-100');
    runFrame();
    const [x = 0] = translateOf() ?? [];
    expect(x).toBeCloseTo(startX + 18, 0);
    expect(frames).toHaveLength(1);
  });

  it('jumps straight to the pointer under reduced motion', () => {
    reduced = true;
    render(<CustomCursor />);
    fireEvent.mouseMove(window, { clientX: 300, clientY: 200 });
    runFrame();
    expect(translateOf()).toEqual([300, 200]);
  });

  it('hides when the pointer leaves the window', () => {
    render(<CustomCursor />);
    fireEvent.mouseMove(window, { clientX: 10, clientY: 10 });
    fireEvent.mouseLeave(document.documentElement);
    expect(cursor()).toHaveClass('opacity-0');
  });

  it('hides over a focused text field but not over an unfocused one or a button', () => {
    render(
      <>
        <CustomCursor />
        <input aria-label="Title" />
        <button type="button">Go</button>
      </>,
    );
    const input = screen.getByLabelText('Title');
    const button = screen.getByRole('button', { name: 'Go' });
    fireEvent.mouseMove(window, { clientX: 5, clientY: 5 });

    vi.mocked(document.elementFromPoint).mockReturnValue(input);
    runFrame();
    expect(cursor()).toHaveClass('opacity-100');
    input.focus();
    runFrame();
    expect(cursor()).toHaveClass('opacity-0');

    vi.mocked(document.elementFromPoint).mockReturnValue(button);
    runFrame();
    expect(cursor()).toHaveClass('opacity-100');
  });

  it('removes its listeners and frame on unmount', () => {
    const add = vi.spyOn(window, 'addEventListener');
    const remove = vi.spyOn(window, 'removeEventListener');
    const { unmount } = render(<CustomCursor />);
    expect(add).toHaveBeenCalledWith('mousemove', expect.any(Function));
    unmount();
    expect(remove).toHaveBeenCalledWith('mousemove', expect.any(Function));
    expect(frames).toHaveLength(0);
    expect(queryListeners).toHaveLength(0);
  });

  it('does nothing on a coarse pointer or small viewport, and starts when the query starts matching', () => {
    desktop = false;
    render(<CustomCursor />);
    expect(frames).toHaveLength(0);
    fireEvent.mouseMove(window, { clientX: 10, clientY: 10 });
    expect(cursor()).toHaveClass('opacity-0');

    act(() => queryListeners.forEach((listener) => listener({ matches: true })));
    expect(frames).toHaveLength(1);
    fireEvent.mouseMove(window, { clientX: 10, clientY: 10 });
    expect(cursor()).toHaveClass('opacity-100');

    act(() => queryListeners.forEach((listener) => listener({ matches: false })));
    expect(frames).toHaveLength(0);
    expect(cursor()).toHaveClass('opacity-0');
  });
});
