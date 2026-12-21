/** The ecohax mark (leaf with a bolt) and lowercase wordmark. `tone` is the surface it sits on. */
export function Logo({ tone = 'light', size = 'md', className = '' }: { tone?: 'light' | 'dark'; size?: 'sm' | 'md' | 'lg'; className?: string }) {
  const dims = { sm: ['h-7 w-7', 'text-xl'], md: ['h-9 w-9', 'text-2xl'], lg: ['h-11 w-11', 'text-3xl'] }[size]
  return (
    <span className={`inline-flex items-center gap-2 ${className}`}>
      <img src="/brand/ecohax-mark.svg" alt="" className={`${dims[0]} ${tone === 'dark' ? 'rounded-[28%] ring-1 ring-white/15' : ''}`} />
      <span className={`font-display font-extrabold leading-none tracking-tight ${dims[1]} ${tone === 'dark' ? 'text-white' : 'text-ink'}`}>
        eco<span className={tone === 'dark' ? 'text-lime' : 'text-forest'}>hax</span>
      </span>
    </span>
  )
}
