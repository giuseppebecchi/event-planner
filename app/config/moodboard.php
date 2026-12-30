<?php

return [
    'enabled' => env('MOODBOARD_STUDIO_ENABLED', env('APP_ENV') === 'local'),
    'openai_key' => env('OPENAI_API_KEY'),
    'image_model' => env('MOODBOARD_IMAGE_MODEL', 'gpt-image-2'),
];
