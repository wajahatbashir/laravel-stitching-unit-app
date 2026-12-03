{{-- Info tooltip: opens on hover or keyboard focus (desktop) and on tap (phone); Esc / tapping elsewhere closes it.
     Colours are explicit (not palette shades) so it reads the same in light and dark mode.
     Usage: <x-tip :text="$text" tone="amber" /> — keeps small notes out of the way of the figures. --}}
@props(['text', 'tone' => 'slate'])
<span x-data="{ o: false }" class="relative inline-flex" @mouseenter="o = true" @mouseleave="o = false" @keydown.escape="o = false" @click.outside="o = false">
    <button type="button" @click.prevent.stop="o = !o" @focus="o = true" @blur="o = false" aria-label="{{ __('Details') }}"
            class="inline-flex h-6 w-6 items-center justify-center rounded-full transition {{ $tone === 'amber' ? 'text-amber-700 hover:text-amber-800' : 'text-slate-400 hover:text-slate-700' }}">
        {{-- outlined "information" icon --}}
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true">
            <circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="7.8" r=".6" fill="currentColor"/>
        </svg>
    </button>
    <span x-show="o" x-cloak x-transition.opacity role="tooltip"
          class="absolute end-0 top-7 z-30 w-60 rounded-xl bg-[#26262c] p-3 text-start text-xs font-normal normal-case leading-relaxed text-[#f1f1f4] shadow-xl ring-1 ring-white/15">{{ $text }}</span>
</span>
