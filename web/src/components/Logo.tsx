export function Logo({ className = "size-8" }: { className?: string }) {
  return (
    <svg viewBox="0 0 512 512" className={className} role="img" aria-label="Klatxt">
      <rect width="512" height="512" rx="112" fill="#1f5f4a" />
      <path
        d="M136 112h240a40 40 0 0 1 40 40v168a40 40 0 0 1-40 40H222l-74 58v-58h-12a40 40 0 0 1-40-40V152a40 40 0 0 1 40-40z"
        fill="#fff"
      />
      <g stroke="#1f5f4a" strokeWidth="38" strokeLinecap="round" fill="none">
        <line x1="206" y1="172" x2="206" y2="300" />
        <line x1="312" y1="172" x2="222" y2="238" />
        <line x1="240" y1="228" x2="316" y2="300" />
      </g>
    </svg>
  );
}
