import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

// Only text-entry fields: over a button or a checkbox the ring stays, over text someone is typing it gets out of the way.
const TEXT_ENTRY_SELECTOR =
  "textarea, input:not([type='checkbox']):not([type='radio']):not([type='submit']):not([type='button']):not([type='file']):not([type='range']):not([type='color']):not([type='image']):not([type='reset'])";
const CURSOR_QUERY = '(min-width: 769px) and (hover: hover) and (pointer: fine)';
const REDUCED_MOTION_QUERY = '(prefers-reduced-motion: reduce)';
/** Share of the remaining gap to the real pointer closed on every animation frame (1 = no trailing). */
export const EASE = 0.18;

/**
 * A decorative ring that trails the real pointer; the native cursor stays visible. Position is written straight to the
 * DOM on every animation frame (React state at mouse-move frequency would re-render the tree), so only the rare
 * visibility changes use state. The look (constant size, `mix-blend-mode: difference`) lives in `globals.css`.
 */
export function CustomCursor() {
  const cursorRef = useRef<HTMLDivElement>(null);
  const [isVisible, setIsVisible] = useState(false);
  const [isSuppressed, setIsSuppressed] = useState(false);

  useEffect(() => {
    if (typeof window.matchMedia !== 'function') return;
    const query = window.matchMedia(CURSOR_QUERY);
    const reducedMotion = window.matchMedia(REDUCED_MOTION_QUERY);

    const pointer = { x: window.innerWidth / 2, y: window.innerHeight / 2 };
    const eased = { ...pointer };
    let frame: number | null = null;
    let suppressed = false;

    const onMouseMove = (event: MouseEvent) => {
      pointer.x = event.clientX;
      pointer.y = event.clientY;
      setIsVisible(true);
    };
    const onLeaveWindow = () => setIsVisible(false);

    const animate = () => {
      const ease = reducedMotion.matches ? 1 : EASE;
      eased.x += (pointer.x - eased.x) * ease;
      eased.y += (pointer.y - eased.y) * ease;
      if (cursorRef.current) {
        cursorRef.current.style.transform = `translate3d(${eased.x}px, ${eased.y}px, 0)`;
      }

      // Polled every frame instead of paired mouseover/mouseout: those never fire when the element under a still pointer is
      // removed from the DOM, which would leave the ring hidden for good.
      const target =
        typeof document.elementFromPoint === 'function'
          ? document.elementFromPoint(pointer.x, pointer.y)
          : null;
      const overFocusedField =
        target !== null && target === document.activeElement && target.matches(TEXT_ENTRY_SELECTOR);
      if (overFocusedField !== suppressed) {
        suppressed = overFocusedField;
        setIsSuppressed(overFocusedField);
      }

      frame = requestAnimationFrame(animate);
    };

    const start = () => {
      if (frame !== null) return;
      frame = requestAnimationFrame(animate);
      window.addEventListener('mousemove', onMouseMove);
      document.documentElement.addEventListener('mouseleave', onLeaveWindow);
    };
    const stop = () => {
      if (frame === null) return;
      cancelAnimationFrame(frame);
      frame = null;
      window.removeEventListener('mousemove', onMouseMove);
      document.documentElement.removeEventListener('mouseleave', onLeaveWindow);
      suppressed = false;
      setIsVisible(false);
      setIsSuppressed(false);
    };
    const onQueryChange = (event: MediaQueryListEvent) => (event.matches ? start() : stop());

    if (query.matches) start();
    query.addEventListener('change', onQueryChange);
    return () => {
      query.removeEventListener('change', onQueryChange);
      stop();
    };
  }, []);

  return (
    <div
      ref={cursorRef}
      aria-hidden="true"
      data-testid="custom-cursor"
      className={cn(
        'pcursor transition-opacity duration-150',
        isVisible && !isSuppressed ? 'opacity-100' : 'opacity-0',
      )}
    >
      <div className="pcursor-ring" />
    </div>
  );
}
