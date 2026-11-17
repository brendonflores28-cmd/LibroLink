<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\UpdateRecordTextRequest;
use App\Http\Requests\Api\V1\UploadRecordFileRequest;
use App\Http\Resources\V1\RecordResource;
use App\Jobs\IndexRecord;
use App\Models\Record;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\NlpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Full copies
 *
 * Upload, view and correct the text of full-copy PDFs (FR-02, FR-03, FR-08).
 */
class RecordFileController extends APIController
{
    /**
     * Upload the PDF
     *
     * multipart/form-data with a "file" field (PDF, up to 50 MB). The text is
     * extracted (OCR for scanned pages), chunked and indexed in the background.
     *
     * @urlParam record integer required Example: 1
     */
    public function store(UploadRecordFileRequest $request, Record $record): RecordResource
    {
        $this->authorize('upload', $record);

        $disk = Storage::disk(config('librolink.records_disk'));

        if ($record->file_path) {
            $disk->delete($record->file_path);
        }

        $path = $request->file('file')->storeAs('records', "record-{$record->id}-".now()->timestamp.'.pdf', [
            'disk' => config('librolink.records_disk'),
            'visibility' => 'private',
        ]);

        $record->forceFill(['file_path' => $path, 'index_status' => 'processing'])->save();

        IndexRecord::dispatch($record->id);
        ActivityLogger::log('upload_pdf', $record);

        return new RecordResource($record);
    }

    /**
     * View the PDF
     *
     * Streams the full copy inline for logged-in users. There is no download
     * option; the viewer adds a watermark with the viewer's name (FR-08).
     * Records on hold return 403 (FR-14).
     *
     * @urlParam record integer required Example: 1
     */
    public function show(Request $request, Record $record): StreamedResponse|JsonResponse
    {
        $this->authorize('view', $record);

        if (! $record->hasFullCopy()) {
            return $this->error('This record has no full copy yet.', 404);
        }

        if (! $record->fullCopyVisibleTo($request->user())) {
            return $this->error('The full copy of this record is on hold. Only the abstract and citation are available.', 403);
        }

        $disk = Storage::disk(config('librolink.records_disk'));

        if (! $disk->exists($record->file_path)) {
            return $this->error('The PDF file is missing from storage.', 404);
        }

        ActivityLogger::log('view_full_copy', $record);

        return $disk->response($record->file_path, "record-{$record->id}.pdf", [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="record-'.$record->id.'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Download the PDF
     *
     * Streams the full copy as a download (attachment) only when downloads are
     * enabled globally (allowDownload) and the user may already open the full copy
     * (the same on-hold check the viewer uses). Otherwise it returns 403.
     *
     * @urlParam record integer required Example: 1
     */
    public function download(Request $request, Record $record): StreamedResponse|JsonResponse
    {
        $this->authorize('view', $record);

        if (! $record->hasFullCopy()) {
            return $this->error('This record has no full copy yet.', 404);
        }

        if (! Setting::allowDownload()) {
            return $this->error('Downloading full copies is currently disabled.', 403);
        }

        if (! $record->fullCopyVisibleTo($request->user())) {
            return $this->error('The full copy of this record is on hold. Only the abstract and citation are available.', 403);
        }

        $disk = Storage::disk(config('librolink.records_disk'));

        if (! $disk->exists($record->file_path)) {
            return $this->error('The PDF file is missing from storage.', 404);
        }

        ActivityLogger::log('download_full_copy', $record);

        return $disk->download($record->file_path, "record-{$record->id}.pdf", [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Extracted text
     *
     * One string per page, for checking OCR results. Librarian only (FR-03).
     *
     * @urlParam record integer required Example: 1
     */
    public function text(Record $record, NlpClient $nlp): JsonResponse
    {
        $this->authorize('editText', $record);

        $pages = $nlp->pages($record->id);

        return $pages === null
            ? $this->error('The NLP service is unavailable or this record has not been indexed yet.', 503)
            : $this->ok('Extracted text', $pages);
    }

    /**
     * Correct the text
     *
     * Saves the corrected text (one string per page) and re-indexes the record.
     *
     * @urlParam record integer required Example: 1
     */
    public function updateText(UpdateRecordTextRequest $request, Record $record, NlpClient $nlp): JsonResponse
    {
        $this->authorize('editText', $record);

        $result = $nlp->updatePages($record->id, $request->input('pages'));

        if ($result === null) {
            return $this->error('The NLP service is unavailable. The text was not saved.', 503);
        }

        ActivityLogger::log('correct_text', $record);

        return $this->ok('Text saved and record re-indexed', $result);
    }
}
