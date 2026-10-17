<?php

return [
    'image_max_pixels' => 4_000_000,
    'image_quality' => 90,
    'thumbnail_max_dimension' => 1280,
    'thumbnail_quality' => 82,
    'deleted_attachment_disk' => env('DELETED_ATTACHMENT_DISK', 'local'),
    'ffmpeg_path' => env('FFMPEG_PATH', 'ffmpeg'),
    'ffprobe_path' => env('FFPROBE_PATH', 'ffprobe'),
];
