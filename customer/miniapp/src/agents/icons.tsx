// The icons of the agents' pictures: lines 2px wide on a 24 grid; those of the tabs are solid
const LINES = {
  back: <path d="M20 12H5M11 5l-7 7 7 7" />,
  right: <path d="M9 6l6 6-6 6" />,
  ok: <path d="M5 12.5l4.5 4.5L19 7.5" />,
  pin: (
    <>
      <path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z" />
      <circle cx="12" cy="9.5" r="2.5" />
    </>
  ),
  phone: <path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A15 15 0 0 1 3 6a2 2 0 0 1 2-2z" />,
  route: (
    <>
      <circle cx="6" cy="19" r="2" />
      <circle cx="18" cy="5" r="2" />
      <path d="M8 19h7a3.5 3.5 0 0 0 0-7H9a3.5 3.5 0 0 1 0-7h7" />
    </>
  ),
  camera: (
    <>
      <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
      <circle cx="12" cy="13" r="3.5" />
    </>
  ),
  plus: <path d="M12 5v14M5 12h14" />,
  minus: <path d="M5 12h14" />,
  find: (
    <>
      <circle cx="11" cy="11" r="6.5" />
      <path d="M16 16l4.5 4.5" />
    </>
  ),
  offline: <path d="M4 4l16 16M8.5 15.5a5 5 0 0 1 6 0M5 12a10 10 0 0 1 5-2.6M14.5 9.5A10 10 0 0 1 19 12" />,
  message: <path d="M4 5h16v11H9l-5 4z" />,
  sum: (
    <>
      <rect x="5" y="3" width="14" height="18" rx="3" />
      <path d="M9 7h6M9 12v.01M12 12v.01M15 12v.01M9 16v.01M12 16v.01M15 16v.01" />
    </>
  ),
  close: <path d="M6 6l12 12M18 6L6 18" />,
  clock: (
    <>
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </>
  ),
  pos: (
    <>
      <rect x="3" y="4" width="18" height="12" rx="2" />
      <path d="M8 20h8M12 16v4" />
    </>
  ),
};

const SOLID = {
  today: (
    <path
      fillRule="evenodd"
      d="M8 2.5a1 1 0 0 1 1 1V4h6v-.5a1 1 0 1 1 2 0V4h1a3 3 0 0 1 3 3v11a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3h1v-.5a1 1 0 0 1 1-1zm8.2 8.3a1 1 0 0 0-1.4-1.4L11 13.2l-1.8-1.8a1 1 0 1 0-1.4 1.4l2.5 2.5a1 1 0 0 0 1.4 0z"
    />
  ),
  places: <path d="M5 3h14l2.5 5.5a3 3 0 0 1-2.5 3.5V19a2 2 0 0 1-2 2h-3v-5h-4v5H7a2 2 0 0 1-2-2v-7a3 3 0 0 1-2.5-3.5z" />,
  pay: <path fillRule="evenodd" d="M5 5h12a2 2 0 0 1 2 2v1h.5A1.5 1.5 0 0 1 21 9.5v8a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5V7a2 2 0 0 1 2-2zm11.5 7a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z" />,
  help: (
    <path
      fillRule="evenodd"
      d="M12 2.5c5.5 0 10 3.9 10 8.7s-4.5 8.7-10 8.7c-1 0-2-.1-2.9-.4L4.5 21.5l.6-4.1C3.2 15.8 2 13.6 2 11.2c0-4.8 4.5-8.7 10-8.7zM8 10a1.3 1.3 0 1 0 0 2.6A1.3 1.3 0 0 0 8 10zm4 0a1.3 1.3 0 1 0 0 2.6 1.3 1.3 0 0 0 0-2.6zm4 0a1.3 1.3 0 1 0 0 2.6 1.3 1.3 0 0 0 0-2.6z"
    />
  ),
};

export type IconName = keyof typeof LINES;

export function Icon({ name, size = 22, width = 2, className }: { name: IconName; size?: number; width?: number; className?: string }) {
  return (
    <svg aria-hidden="true" width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={width} strokeLinecap="round" strokeLinejoin="round" className={`block shrink-0 ${className ?? ''}`}>
      {LINES[name]}
    </svg>
  );
}

export const TabIcon = ({ name }: { name: keyof typeof SOLID }) => (
  <svg aria-hidden="true" width={26} height={26} viewBox="0 0 24 24" fill="currentColor" className="block">
    {SOLID[name]}
  </svg>
);
