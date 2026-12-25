<?php

/*
|--------------------------------------------------------------------------
| Trợ lý AI — OpenAI-compatible + phân tích nội bộ khi chưa cấu hình
|--------------------------------------------------------------------------
| AI_BASE_URL: endpoint gốc dạng https://api.openai.com/v1 (hoặc tương thích
| OpenAI: Gemini, DeepSeek, OpenRouter...). AI_API_KEY rỗng => hệ thống dùng
| phân tích nội bộ trên dữ liệu thật (cảnh báo trễ, tải nhóm, thiếu vật tư),
| không gọi ra ngoài. AI chỉ đề xuất; không tự sửa giá, lịch hay tồn kho.
*/

return [
    'enabled' => env('AI_ENABLED', true),
    'base_url' => rtrim(env('AI_BASE_URL', 'https://api.openai.com/v1'), '/'),
    'api_key' => env('AI_API_KEY', ''),
    'model' => env('AI_MODEL', 'gpt-4o-mini'),
    'timeout' => (int) env('AI_TIMEOUT', 45),
];
