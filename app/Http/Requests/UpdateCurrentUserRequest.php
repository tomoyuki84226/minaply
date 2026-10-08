<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCurrentUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'display_name.required' => '表示名を入力してください。',
            'display_name.max' => '表示名は255文字以内で入力してください。',
            'bio.max' => '自己紹介は500文字以内で入力してください。',
            'avatar.image' => '画像ファイルを選択してください。',
            'avatar.mimes' => 'アバターにはJPEG、PNG、WebP形式の画像を選択してください。',
            'avatar.max' => 'アバター画像は2MB以内にしてください。',
        ];
    }
}
