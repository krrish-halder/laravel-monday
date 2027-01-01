<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use Illuminate\Http\UploadedFile;
use KrrishHalder\LaravelMonday\Columns;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class FilesTest extends LiveTestCase
{
    public function test_upload_read_and_clear_files(): void
    {
        $boardId = $this->createBoard();
        $columnId = $this->createColumn($boardId, 'file', 'Contracts');
        $itemId = Monday::items()->create($boardId, 'Item with files')->id;

        $path = tempnam(sys_get_temp_dir(), 'monday');
        file_put_contents($path, 'The signed contract');

        try {
            $contract = Monday::files()->addToColumn($itemId, $columnId, $path, name: 'contract ü.pdf');
            $this->assertSame(['contract ü.pdf', '.pdf', 19], [$contract->name, $contract->extension, $contract->size]);
            $this->assertNotNull($contract->url);
            $this->assertNotNull($contract->publicUrl);

            // Uploading again keeps the files already in the column.
            $upload = UploadedFile::fake()->createWithContent('invoice.txt', 'Invoice');
            Monday::files()->addToColumn($itemId, $columnId, $upload);

            $update = Monday::updates()->create($itemId, 'See attached');
            Monday::files()->addToUpdate($update->id, fopen($path, 'r'), name: 'attached.txt');
        } finally {
            unlink($path);
        }

        $this->assertSame(['contract ü.pdf', 'invoice.txt'], Monday::files()->forItem($itemId, [$columnId])->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['contract ü.pdf', 'invoice.txt', 'attached.txt'], Monday::files()->forItem($itemId)->pluck('name')->all());
        $this->assertSame(['attached.txt'], Monday::updates()->find($update->id)->files->pluck('name')->all());
        $this->assertSame('contract ü.pdf', Monday::files()->find($contract->id)->name);

        Monday::items()->update($boardId, $itemId, [$columnId => Columns::clear()]);

        $this->assertTrue(Monday::files()->forItem($itemId, [$columnId])->isEmpty());
        $this->assertNull(Monday::files()->find($contract->id));
    }
}
