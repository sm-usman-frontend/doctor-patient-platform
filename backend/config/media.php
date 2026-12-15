<?php

return [
    // Clinic video ki duration server par ffprobe se check hoti hai.
    // Production server par ffprobe install hona lazmi hai, warna yahan
    // FFPROBE_PATH mein us ka pura path likh dein.
    'ffprobe_path' => env('FFPROBE_PATH', 'ffprobe'),
    'clinic_video_max_seconds' => 15,
];
