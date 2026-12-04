<?php

/*
| Design 2 shell (the header's search trigger and "More"): PROPOSED copy, not in the approved DOCX files. Read as
| d2p('shell.…'), shown with @proposed, listed in docs/proposed-copy.md for approval. Approved strings (the seven
| navigation labels, the CTA, the language labels, the brand name, the mega menu's labels) come from ui() /
| content() instead. Design 2.1 retired the invented short CTA, "Related guides" and the language codes
| "EN · ع · RU" (brief D12, D13, D48); "More" came back with the one-row header (owner, 2026-12-04: priority+).
*/

return [
    // Header search trigger: placeholder of the palette's field (also the accessible name of the icon button).
    'search_placeholder' => 'Search services, guides, FAQs',

    // Header search trigger: its tooltip, naming the "/" shortcut (brief D14: no visible key cap).
    'search_tip' => 'Search (/)',

    // Header (owner, 2026-12-04, "priority+"): the dropdown at the end of the row holding the links that do not fit.
    'nav_more' => 'More',
];
