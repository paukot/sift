<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\Data\CvFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

/**
 * A CV version: a name, a note and optionally the PDF.
 */
final class CvRequest extends WorkflowRequest
{
    private const MAX_FILE_KILOBYTES = 5 * 1024;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', File::types(['pdf'])->max(self::MAX_FILE_KILOBYTES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.uploaded' => 'The file could not be uploaded. It can be at most 5 MB, and the server may allow less.',
            'file.max' => 'The file can be at most 5 MB.',
            'file.mimes' => 'The file has to be a PDF.',
        ];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    public function note(): ?string
    {
        return $this->optionalString('note');
    }

    public function cvFile(): ?CvFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? new CvFile($file->getClientOriginalName(), $file->getContent()) : null;
    }
}
