<?php
/**
 * SIGAV-UAGRM | Biblioteca de Iconos Vectoriales SVG Profesionales
 * Estilo minimalista, sobrio y corporativo (Lucide / Feather SVG).
 * Sin emojis de mensajería.
 */

function sigav_icon(string $name, int $size = 18, string $class = ''): string
{
    $classAttr = $class !== '' ? ' class="' . htmlspecialchars($class) . '"' : '';
    $s = (int) $size;
    $attrs = 'width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"' . $classAttr;

    switch ($name) {
        case 'dashboard':
        case 'activity':
            return '<svg ' . $attrs . '><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>';

        case 'bitacora':
        case 'clipboard':
            return '<svg ' . $attrs . '><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><path d="M9 12h6"/><path d="M9 16h6"/></svg>';

        case 'ia':
        case 'cpu':
            return '<svg ' . $attrs . '><rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3"/><path d="M15 1v3"/><path d="M9 20v3"/><path d="M15 20v3"/><path d="M20 9h3"/><path d="M20 14h3"/><path d="M1 9h3"/><path d="M1 14h3"/></svg>';

        case 'car':
        case 'padron':
            return '<svg ' . $attrs . '><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9C2.1 11.1 2 11.5 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>';

        case 'moto':
            return '<svg ' . $attrs . '><circle cx="5" cy="16" r="3"/><circle cx="19" cy="16" r="3"/><path d="M12 17h4l2-6H9l-2 3"/><path d="m14 8 2 3"/><circle cx="13" cy="6" r="1"/></svg>';

        case 'bici':
            return '<svg ' . $attrs . '><circle cx="5.5" cy="17.5" r="3.5"/><circle cx="18.5" cy="17.5" r="3.5"/><path d="M15 6a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-3 11.5L9 12l3-3 3 4.5 3-3"/></svg>';

        case 'camara':
        case 'video':
            return '<svg ' . $attrs . '><path d="m22 8-6 4 6 4V8Z"/><rect width="14" height="12" x="2" y="6" rx="2" ry="2"/></svg>';

        case 'usuarios':
        case 'user':
            return '<svg ' . $attrs . '><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';

        case 'shield-alert':
        case 'alerta':
            return '<svg ' . $attrs . '><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';

        case 'check':
        case 'shield-check':
            return '<svg ' . $attrs . '><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>';

        case 'arrow-down-left':
        case 'ingreso':
            return '<svg ' . $attrs . '><path d="M17 7 7 17"/><path d="M17 17H7V7"/></svg>';

        case 'arrow-up-right':
        case 'salida':
            return '<svg ' . $attrs . '><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>';

        case 'sun':
            return '<svg ' . $attrs . '><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>';

        case 'moon':
            return '<svg ' . $attrs . '><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';

        case 'upload':
            return '<svg ' . $attrs . '><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>';

        case 'image':
            return '<svg ' . $attrs . '><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>';

        case 'zap':
            return '<svg ' . $attrs . '><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';

        case 'camera':
            return '<svg ' . $attrs . '><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>';

        case 'play':
            return '<svg ' . $attrs . '><polygon points="6 3 20 12 6 21 6 3"/></svg>';

        case 'square':
            return '<svg ' . $attrs . '><rect width="18" height="18" x="3" y="3" rx="2"/></svg>';

        case 'search':
            return '<svg ' . $attrs . '><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';

        case 'filter':
            return '<svg ' . $attrs . '><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>';

        case 'download':
            return '<svg ' . $attrs . '><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';

        case 'person':
            return '<svg ' . $attrs . '><circle cx="12" cy="7" r="4"/><path d="M5.5 21a6.5 6.5 0 0 1 13 0"/></svg>';

        case 'alert-triangle':
            return '<svg ' . $attrs . '><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';

        case 'log-out':
            return '<svg ' . $attrs . '><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';

        case 'edit':
            return '<svg ' . $attrs . '><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>';

        case 'trash':
            return '<svg ' . $attrs . '><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

        case 'film':
            return '<svg ' . $attrs . '><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M7 3v18"/><path d="M3 7.5h4"/><path d="M3 12h18"/><path d="M3 16.5h4"/><path d="M17 3v18"/><path d="M17 7.5h4"/><path d="M17 16.5h4"/></svg>';

        case 'refresh':
            return '<svg ' . $attrs . '><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>';

        default:
            return '<svg ' . $attrs . '><circle cx="12" cy="12" r="10"/></svg>';
    }
}
