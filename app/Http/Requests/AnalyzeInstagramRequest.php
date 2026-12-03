<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnalyzeInstagramRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $username = $this->input('username');
        if (! is_string($username)) {
            return;
        }

        $username = trim($username);
        if (preg_match('~\Ahttps?://(?:www\.)?instagram\.com/([a-z0-9_.]{1,30})/?(?:\?[^#\s]*)?\z~i', $username, $parts)) {
            $username = $parts[1];
        } elseif (str_starts_with($username, '@')) {
            $username = substr($username, 1);
        }

        $this->merge(['username' => strtolower($username)]);
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:30', 'regex:/\A(?!\.)(?!.*\.\.)[a-z0-9_.]+(?<!\.)\z/', 'not_in:p,reel,reels,tv,stories,explore,accounts,direct,about'],
            'days' => ['sometimes', 'required', 'integer', 'in:7,30,60,90,180,365'],
            'limit' => ['sometimes', 'required', 'integer', 'in:10,30,50'],
        ];
    }
}
