<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLinkCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['url' => ['required', 'url:http,https', 'max:2048']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'url.required' => 'URLを入力してください。',
            'url.url' => 'httpまたはhttpsのURLを入力してください。',
            'url.max' => 'URLは2048文字以内で入力してください。',
        ];
    }
}
