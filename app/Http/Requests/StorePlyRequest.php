<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePlyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:2000'],
            'rating' => ['required', 'integer', 'between:0,5'],
            'attachments' => ['nullable', 'array', 'max:2'],
            'attachments.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm', 'max:102400'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $files = $this->file('attachments', []);
            $videoCount = collect($files)->filter(fn ($file): bool => str_starts_with((string) $file->getMimeType(), 'video/'))->count();

            if ($videoCount > 0 && count($files) !== 1) {
                $validator->errors()->add('attachments', '動画は1本だけ添付でき、画像とは同時に添付できません。');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required' => 'plyを入力してください。',
            'body.max' => 'plyは2000文字以内で入力してください。',
            'rating.required' => '評価を選択してください。',
            'rating.between' => '評価は0から5で選択してください。',
            'attachments.max' => '画像は2枚まで添付できます。',
            'attachments.*.mimetypes' => 'JPEG、PNG、WebP画像またはMP4、WebM動画を選択してください。',
            'attachments.*.max' => '添付ファイルは1つ100MB以内にしてください。',
        ];
    }
}
