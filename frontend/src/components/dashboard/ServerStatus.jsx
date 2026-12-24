import { useServerStatus } from '../../hooks/useServerStatus.js'

const LOOK = {
  checking: ['Connecting', 'bg-ink/35', 'Checking the MetalIndex server'],
  online: ['Online', 'bg-leaf-500', 'The MetalIndex server and its database are responding'],
  degraded: ['Database down', 'bg-[#f2a12f]', 'The server responds, but its database does not'],
  offline: ['Offline', 'bg-red-500', 'The MetalIndex server cannot be reached'],
}

/** Live server status in the top bar. */
export default function ServerStatus() {
  const { status, latency, checkedAt } = useServerStatus()
  const [label, dot, hint] = LOOK[status]
  const title = checkedAt ? `${hint}. Last checked at ${new Date(checkedAt).toLocaleTimeString()}.` : hint

  return (
    <div title={title} className="flex shrink-0 items-center gap-2 rounded-full p-1.5 text-[12px] font-semibold text-ink sm:bg-white sm:px-2.5 sm:ring-1 sm:ring-ink/10">
      <span className="relative flex h-2.5 w-2.5" aria-hidden="true">
        {status === 'online' && <span className="absolute inset-0 animate-ping rounded-full bg-leaf-500 opacity-60" />}
        <span className={`relative h-2.5 w-2.5 rounded-full ${dot}`} />
      </span>
      <span role="status" className="sr-only sm:not-sr-only">
        <span className="sr-only">Server: </span>
        {label}
      </span>
      {latency != null && <span className="hidden font-normal tabular-nums text-ink/55 2xl:inline">{latency} ms</span>}
    </div>
  )
}
