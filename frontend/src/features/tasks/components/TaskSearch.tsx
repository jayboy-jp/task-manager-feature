import { Search, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { TOPBAR_SLOT_ID } from '@/app/layouts/Topbar';
import { Input } from '@/components/ui/input';
import { appEvents } from '@/lib/events';
import { SEARCH_MAX_LENGTH } from '../constants';

const DEBOUNCE_MS = 300;

interface TaskSearchProps {
  /** The search text in the URL. */
  value: string;
  onSearch: (query: string) => void;
}

/**
 * The page search box. It sits in the top bar when the shell offers a slot (the `/` shortcut focuses it),
 * and inline otherwise. Typing is debounced so the URL, and the request, change once per pause rather than per key.
 */
export function TaskSearch({ value, onSearch }: TaskSearchProps) {
  const [text, setText] = useState(value);
  const [slot, setSlot] = useState<HTMLElement | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
  const lastSent = useRef(value);
  // The debounce fires later than the render that scheduled it. onSearch closes over the router's search params of
  // ITS render, so calling a stale one would write the typed text onto filters the user has since changed.
  const onSearchRef = useRef(onSearch);
  useEffect(() => {
    onSearchRef.current = onSearch;
  }, [onSearch]);

  useEffect(() => setSlot(document.getElementById(TOPBAR_SLOT_ID)), []);
  useEffect(() => appEvents.on('search:focus', () => inputRef.current?.focus()), []);
  useEffect(() => () => clearTimeout(timer.current), []);

  // The URL changed by itself (Clear filters, back button): follow it, unless it is our own debounced write.
  useEffect(() => {
    if (value !== lastSent.current) {
      lastSent.current = value;
      clearTimeout(timer.current);
      setText(value);
    }
  }, [value]);

  function change(next: string) {
    setText(next);
    clearTimeout(timer.current);
    timer.current = setTimeout(() => {
      lastSent.current = next.trim();
      onSearchRef.current(next.trim());
    }, DEBOUNCE_MS);
  }

  const box = (
    <div role="search" className="w-full max-w-md">
      <Input
        ref={inputRef}
        enterKeyHint="search"
        aria-label="Search tasks"
        placeholder="Search tasks"
        maxLength={SEARCH_MAX_LENGTH}
        value={text}
        onChange={(event) => change(event.target.value)}
        onKeyDown={(event) => {
          if (event.key === 'Escape' && text !== '') {
            event.preventDefault();
            change('');
          }
        }}
        startAdornment={<Search aria-hidden="true" />}
        endAdornment={
          text !== '' ? (
            <button
              type="button"
              aria-label="Clear search"
              onClick={() => {
                change('');
                inputRef.current?.focus();
              }}
              className="grid size-7 place-items-center rounded-md text-muted-foreground hover:bg-surface-muted hover:text-foreground"
            >
              <X className="size-4" aria-hidden="true" />
            </button>
          ) : undefined
        }
      />
    </div>
  );
  return slot ? createPortal(box, slot) : box;
}
