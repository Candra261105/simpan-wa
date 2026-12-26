<button type="button" @click="$store.theme.toggle()" class="btn btn-ghost btn-sm theme-toggle"
        :aria-pressed="$store.theme.dark.toString()" aria-label="Ganti tema terang atau gelap">
    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
        <path d="M20.5 13A8.5 8.5 0 0 1 11 3.5 8.5 8.5 0 1 0 20.5 13Z" stroke-linejoin="round"/>
    </svg>
    @unless($compact ?? false)<span>Tema</span>@endunless
</button>
