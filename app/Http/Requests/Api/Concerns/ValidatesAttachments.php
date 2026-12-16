<?php

namespace App\Http\Requests\Api\Concerns;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

trait ValidatesAttachments
{
    /**
     * Rules for an `attachments[]` upload, driven by config/attachments.php.
     *
     * File::types() checks the extension AND the real mime type sniffed from the
     * file's content, so renaming `evil.html` to `evil.png` does not get through.
     *
     * @return array<string, list<mixed>>
     */
    protected function attachmentRules(bool $required): array
    {
        return [
            'attachments' => [
                $required ? 'required' : 'sometimes',
                'array',
                $required ? 'min:1' : 'min:0',
                'max:'.config('attachments.max_files'),
            ],

            'attachments.*' => [
                File::types(config('attachments.extensions'))
                    ->max(config('attachments.max_size_kb')),

                // A cheap header check, so an obviously broken image is refused here
                // with a 422 instead of failing later while the thumbnail is made.
                function (string $attribute, mixed $value, Closure $fail) {
                    if ($value instanceof UploadedFile
                        && str_starts_with((string) $value->getMimeType(), 'image/')
                        && @getimagesize($value->getRealPath()) === false) {
                        $fail('The :attribute is not a valid image.');
                    }
                },
            ],
        ];
    }
}
