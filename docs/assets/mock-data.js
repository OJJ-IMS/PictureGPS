/* Mock photo dataset for the static preview. Coordinates loosely
 * cluster around a London-ish site so the Leaflet map is sensible.
 * Images are sourced from picsum.photos with deterministic seeds. */
window.PE_MOCK = {
    project: {
        name:      'Riverside Tower — Phase 2',
        reference: 'RT-P2-2026'
    },
    folders: [
        { id: 1, label: 'North Elevation' },
        { id: 2, label: 'Phase 1 — Foundations' },
        { id: 3, label: 'Mechanical Plant Room' }
    ],
    operatives: [
        { id: 11, name: 'Sam Carter'   },
        { id: 12, name: 'Priya Kapoor' },
        { id: 13, name: 'Joe Bloggs'   }
    ],
    photos: [
        {
            id: 101, folder_id: 1, folder_label: 'North Elevation',
            user_name: 'Sam Carter',
            captured_at: '2026-05-04 09:14:22',
            latitude: 51.50820, longitude: -0.10570,
            is_verified: 1,
            notes: 'Cladding panel C-14 fitted; sealant pending QA sign-off.',
            url: 'https://picsum.photos/seed/pe-101/640/480'
        },
        {
            id: 102, folder_id: 1, folder_label: 'North Elevation',
            user_name: 'Priya Kapoor',
            captured_at: '2026-05-04 11:02:48',
            latitude: 51.50831, longitude: -0.10612,
            is_verified: 1,
            notes: 'Window frame W-7: gasket alignment OK.',
            url: 'https://picsum.photos/seed/pe-102/640/480'
        },
        {
            id: 103, folder_id: 2, folder_label: 'Phase 1 — Foundations',
            user_name: 'Joe Bloggs',
            captured_at: '2026-04-22 14:48:09',
            latitude: 51.50763, longitude: -0.10488,
            is_verified: 0,
            notes: 'Crack on north footing — uploaded from gallery, GPS from EXIF only.',
            url: 'https://picsum.photos/seed/pe-103/640/480'
        },
        {
            id: 104, folder_id: 1, folder_label: 'North Elevation',
            user_name: 'Sam Carter',
            captured_at: '2026-05-05 08:30:11',
            latitude: 51.50845, longitude: -0.10524,
            is_verified: 1,
            notes: 'Scaffold tie-in inspection — signed off by site manager.',
            url: 'https://picsum.photos/seed/pe-104/640/480'
        },
        {
            id: 105, folder_id: 3, folder_label: 'Mechanical Plant Room',
            user_name: 'Priya Kapoor',
            captured_at: '2026-05-03 16:21:55',
            latitude: 51.50798, longitude: -0.10641,
            is_verified: 1,
            notes: 'AHU-2 commissioning checklist photo.',
            url: 'https://picsum.photos/seed/pe-105/640/480'
        },
        {
            id: 106, folder_id: 3, folder_label: 'Mechanical Plant Room',
            user_name: 'Joe Bloggs',
            captured_at: '2026-05-02 10:11:30',
            latitude: 51.50792, longitude: -0.10662,
            is_verified: 0,
            notes: 'Pipework labelling — gallery upload, treat as unverified.',
            url: 'https://picsum.photos/seed/pe-106/640/480'
        },
        {
            id: 107, folder_id: 2, folder_label: 'Phase 1 — Foundations',
            user_name: 'Sam Carter',
            captured_at: '2026-04-19 07:02:14',
            latitude: 51.50751, longitude: -0.10473,
            is_verified: 1,
            notes: 'Rebar inspection prior to pour.',
            url: 'https://picsum.photos/seed/pe-107/640/480'
        },
        {
            id: 108, folder_id: 1, folder_label: 'North Elevation',
            user_name: 'Priya Kapoor',
            captured_at: '2026-05-06 06:48:01',
            latitude: 51.50838, longitude: -0.10599,
            is_verified: 1,
            notes: '',
            url: 'https://picsum.photos/seed/pe-108/640/480'
        }
    ]
};
