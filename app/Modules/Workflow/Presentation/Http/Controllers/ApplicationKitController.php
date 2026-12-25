<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\Data\Cv;
use App\Modules\Workflow\Application\Data\SavedAnswer;
use App\Modules\Workflow\Application\ReadApplicationKit;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page where the signed-in user keeps their CV versions and saved answers.
 */
final class ApplicationKitController
{
    public function __invoke(WorkflowRequest $request, ReadApplicationKit $read): Response
    {
        $kit = $read($request->userId());
        $sent = [];

        foreach ($read->results($request->userId()) as $result) {
            $sent[$result->cvId] = $result->sent;
        }

        return Inertia::render('Applications/Kit', [
            'cvs' => array_map(static fn (Cv $cv): array => [
                'id' => $cv->id,
                'name' => $cv->name,
                'note' => $cv->note,
                'fileName' => $cv->fileName,
                'fileSize' => $cv->fileSize,
                'lastUsedAt' => $cv->lastUsedAt?->format(DATE_ATOM),
                'isRetired' => $cv->retiredAt !== null,
                'sent' => $sent[$cv->id] ?? 0,
                'urls' => [
                    'update' => route('applications.kit.cvs.update', $cv->id, absolute: false),
                    'destroy' => route('applications.kit.cvs.destroy', $cv->id, absolute: false),
                    'offer' => route('applications.kit.cvs.offer', $cv->id, absolute: false),
                    'file' => $cv->fileName === null ? null : route('applications.kit.cvs.file', $cv->id, absolute: false),
                ],
            ], $kit->cvs),
            'answers' => array_map(static fn (SavedAnswer $answer): array => [
                'id' => $answer->id,
                'label' => $answer->label,
                'body' => $answer->body,
                'urls' => [
                    'update' => route('applications.kit.answers.update', $answer->id, absolute: false),
                    'destroy' => route('applications.kit.answers.destroy', $answer->id, absolute: false),
                ],
            ], $kit->answers),
            'urls' => [
                'storeCv' => route('applications.kit.cvs.store', absolute: false),
                'storeAnswer' => route('applications.kit.answers.store', absolute: false),
                'applications' => route('applications.index', absolute: false),
            ],
        ]);
    }
}
