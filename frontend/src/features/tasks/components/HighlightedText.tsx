import { splitHighlight } from '../search-highlight';

/** Wraps the parts of `text` that match the search `query` in `<mark>` (a literal, case-insensitive match). */
export function HighlightedText({ text, query }: { text: string; query: string }) {
  return (
    <>
      {splitHighlight(text, query).map((part, index) =>
        part.match ? (
          <mark key={index} className="rounded-sm bg-warning-soft px-0.5 text-inherit">
            {part.text}
          </mark>
        ) : (
          part.text
        ),
      )}
    </>
  );
}
