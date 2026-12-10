@props(['name' => 'grid'])
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('grid')<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>@break
        @case('shield')<path d="M12 3 19 6v5c0 4.6-2.8 7.8-7 10-4.2-2.2-7-5.4-7-10V6l7-3Z"/><path d="m9 12 2 2 4-4"/>@break
        @case('users')<path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="7.5" r="3.5"/><path d="M16 4.3a3.5 3.5 0 0 1 0 6.8M17 15h.5a3.5 3.5 0 0 1 3.5 3.5V20"/>@break
        @case('orders')<path d="M4 5.5h16v15H4z"/><path d="M8 3.5v4M16 3.5v4M4 10h16M8 14h3M8 17h6"/>@break
        @case('map')<path d="m3.5 6 5.5-3 6 3 5.5-3v15l-5.5 3-6-3-5.5 3V6Z"/><path d="M9 3v15M15 6v15"/><circle cx="12" cy="10" r="1.5"/>@break
        @case('chat')<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>@break
        @case('driver')<circle cx="12" cy="8" r="3.5"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0M18 5.5h3M19.5 4v3"/>@break
        @case('truck')<path d="M3 6h11v11H3zM14 10h4l3 3v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>@break
        @case('building')<path d="M4 20V5l8-2v17M12 9h8v11M7 7h2M7 11h2M7 15h2M15 12h2M15 16h2M3 20h18"/>@break
        @case('receipt')<path d="M6 3.5h12v17l-3-2-3 2-3-2-3 2v-17Z"/><path d="M9 8h6M9 12h6M9 16h3"/>@break
        @case('wrench')<path d="M14.5 6.5a5 5 0 0 0-6.7 6.7L3 18l3 3 4.8-4.8a5 5 0 0 0 6.7-6.7L14 13l-3-3 3.5-3.5Z"/>@break
        @case('tools')<path d="m14 7 3-3 3 3-3 3M4 20l9.5-9.5M6 5l2-2 5 5-2 2M12 13l2-2 6 6-2 2z"/>@break
        @case('history')<path d="M4 7v5h5M5 12a7.5 7.5 0 1 1 2.2 5.3M12 7v5l3 2"/>@break
        @default<circle cx="12" cy="12" r="8"/><path d="M12 8v4M12 16h.01"/>
    @endswitch
</svg>
