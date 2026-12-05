<?php

namespace App\Http\Requests\Business;

use App\Rules\SafePublicUrl;
use Illuminate\Foundation\Http\FormRequest;

class SaveBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $step = (int) $this->input('step', 1);

        $rules = [
            'step' => ['nullable', 'integer', 'min:1', 'max:3'],
            'action' => ['nullable', 'in:save_draft,next,finish'],
            'name' => [$step === 1 || $this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:191'],
            'city' => [$step === 1 || $this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:4000'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:191'],
            'website_url' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'instagram_url' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'facebook_url' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'linkedin_url' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'google_business_url' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'other_social_links' => ['nullable', 'array', 'max:10'],
            'other_social_links.*' => ['nullable', 'string', 'max:500', new SafePublicUrl()],
            'other_social_links_text' => ['nullable', 'string', 'max:2500'],
        ];

        return $rules;
    }

    /**
     * Normalize any newline-separated social links into a clean URL array.
     *
     * @return list<string>
     */
    public function normalizedOtherSocialLinks(): array
    {
        $links = [];

        $arrayInput = $this->input('other_social_links', []);
        if (is_array($arrayInput)) {
            foreach ($arrayInput as $item) {
                $trimmed = is_string($item) ? trim($item) : '';
                if ($trimmed !== '') {
                    $links[] = $trimmed;
                }
            }
        }

        $textInput = $this->input('other_social_links_text');
        if (is_string($textInput) && trim($textInput) !== '') {
            foreach (preg_split('/\r\n|\r|\n/', $textInput) as $line) {
                $trimmed = trim((string) $line);
                if ($trimmed !== '') {
                    $links[] = $trimmed;
                }
            }
        }

        return array_values(array_unique($links));
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $rule = new SafePublicUrl();
            foreach ($this->normalizedOtherSocialLinks() as $idx => $link) {
                if (! filter_var($link, FILTER_VALIDATE_URL)) {
                    $validator->errors()->add('other_social_links_text', "Social link #" . ($idx + 1) . ' is not a valid URL.');
                    continue;
                }
                $rule->validate("other_social_links_text", $link, function (string $message) use ($validator, $idx) {
                    $validator->errors()->add('other_social_links_text', "Social link #" . ($idx + 1) . ": {$message}");
                });
            }
        });
    }
}

