import { CalendarClock, Check, Flame } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

/** One floating task card of the hero collage: purely decorative, drawn with markup and no images. */
function MockTask({
  title,
  tag,
  tone,
  done = false,
  className,
  tilt,
}: {
  title: string;
  tag: string;
  tone: 'danger' | 'warning' | 'primary' | 'success';
  done?: boolean;
  className: string;
  tilt: string;
}) {
  return (
    <div
      style={{ '--tilt': tilt } as React.CSSProperties}
      className={`absolute w-[300px] animate-float rounded-[20px] bg-white p-4 text-[#1c1a40] shadow-lg ${className}`}
    >
      <div className="flex items-center gap-3">
        <span
          className={`grid size-6 shrink-0 place-items-center rounded-full border-2 ${done ? 'border-[#1e9e57] bg-[#1e9e57] text-white' : 'border-[#b8bdd6]'}`}
        >
          {done && <Check className="size-3.5" strokeWidth={3} />}
        </span>
        <span
          className={`flex-1 truncate text-[15px] font-medium ${done ? 'text-[#666985] line-through' : ''}`}
        >
          {title}
        </span>
        <Badge tone={tone}>{tag}</Badge>
      </div>
      <div className="mt-3 flex items-center gap-2 text-xs text-[#5a5d7a]">
        <CalendarClock className="size-3.5" />
        <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-[#dcdde8]">
          <span
            className={`block h-full rounded-full ${done ? 'w-full bg-[#1e9e57]' : 'w-2/3 bg-[#1963fd]'}`}
          />
        </span>
      </div>
    </div>
  );
}

/** The sign-in screens' left half: a stack of task cards around a completion ring (decorative, so aria-hidden). */
export function AuthHero() {
  return (
    <div aria-hidden="true" className="light relative mx-auto h-[520px] w-[460px] select-none">
      <div className="absolute left-1/2 top-1/2 size-[380px] -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#4f83ff]/20 blur-3xl" />
      <MockTask
        title="Review launch checklist"
        tag="Urgent"
        tone="danger"
        tilt="-5deg"
        className="left-2 top-6 opacity-90"
      />
      <MockTask
        title="Plan sprint demo"
        tag="High"
        tone="warning"
        tilt="3deg"
        className="right-0 top-[118px]"
      />
      <MockTask
        title="Send weekly update"
        tag="Done"
        tone="success"
        done
        tilt="-2deg"
        className="left-6 top-[238px]"
      />
      <div
        style={{ '--tilt': '0deg' } as React.CSSProperties}
        className="absolute bottom-6 right-4 grid size-[150px] animate-float place-items-center rounded-full bg-white shadow-lg [animation-delay:-2s]"
      >
        <svg viewBox="0 0 120 120" className="size-[130px] -rotate-90">
          <circle cx="60" cy="60" r="50" fill="none" stroke="#dcdde8" strokeWidth="11" />
          <circle
            cx="60"
            cy="60"
            r="50"
            fill="none"
            stroke="#1e9e57"
            strokeWidth="11"
            strokeLinecap="round"
            strokeDasharray="314"
            strokeDashoffset="76"
          />
        </svg>
        <span className="absolute text-center leading-none text-[#1c1a40]">
          <span className="block text-3xl font-semibold">76%</span>
          <span className="mt-1 block text-[11px] font-medium text-[#5a5d7a]">done today</span>
        </span>
      </div>
      <span className="absolute bottom-[70px] left-2 inline-flex animate-float items-center gap-2 rounded-full bg-white/15 px-4 py-2 text-sm font-medium text-white backdrop-blur [animation-delay:-4s] [border:1px_solid_rgb(255_255_255/0.3)]">
        <Flame className="size-4 text-[#ffd36e]" /> 12 day streak
      </span>
    </div>
  );
}
