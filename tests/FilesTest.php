<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Asset;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;

class FilesTest extends TestCase
{
    private string $directory;

    /**
     * @var list<string>
     */
    private array $bodies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/laravel-monday-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_add_to_column_uploads_the_file_to_the_file_endpoint(): void
    {
        $this->fakeUpload('add_file_to_column');

        $asset = Monday::files()->addToColumn(10, 'files', $this->file('report.pdf', 'PDF contents'));

        $this->assertInstanceOf(Asset::class, $asset);
        $this->assertSame(['99', 'report.pdf', '.pdf', 12, '7'], [$asset->id, $asset->name, $asset->extension, $asset->size, $asset->uploadedById]);
        $this->assertSame('https://files.example.com/report.pdf?expires=3600', $asset->publicUrl);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.monday.com/v2/file'
            && $request->isMultipart()
            && $request->header('Authorization') === ['test-token']
            && $request->header('API-Version') === ['2026-10']);

        // monday.com's documented format: the query, the other variables, and a
        // map that points the $file variable at the file part.
        $body = $this->bodies[0];
        $this->assertMatchesRegularExpression('/name="query"\r\n(?:[^\r\n]+\r\n)*\r\nmutation .*add_file_to_column \(item_id: \$item, column_id: \$column, file: \$file\)/s', $body);
        $this->assertPart($body, 'name="variables"', '{"item":"10","column":"files"}');
        $this->assertPart($body, 'name="map"', '{"file":"variables.file"}');
        $this->assertPart($body, 'name="file"; filename="report.pdf"', 'PDF contents');
    }

    public function test_add_to_update_takes_a_stream_with_a_name(): void
    {
        $this->fakeUpload('add_file_to_update');
        $stream = fopen($this->file('tmp-123', 'Streamed'), 'r');

        Monday::files()->addToUpdate('5', $stream, name: 'notes.txt');

        $this->assertPart($this->bodies[0], 'name="variables"', '{"update":"5"}');
        $this->assertPart($this->bodies[0], 'name="file"; filename="notes.txt"', 'Streamed');
        $this->assertStringContainsString('add_file_to_update (update_id: $update, file: $file)', $this->bodies[0]);

        // Your stream stays open; you opened it.
        $this->assertTrue(is_resource($stream));
    }

    public function test_a_stream_needs_a_name(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pass a file name for the stream');

        Monday::files()->addToUpdate(5, fopen($this->file('notes.txt', 'x'), 'r'));
    }

    public function test_uploaded_files_keep_the_name_they_were_uploaded_with(): void
    {
        $this->fakeUpload('add_file_to_column');

        Monday::files()->addToColumn(10, 'files', UploadedFile::fake()->createWithContent('invoice.pdf', 'Invoice'));
        Monday::files()->addToColumn(10, 'files', UploadedFile::fake()->createWithContent('invoice.pdf', 'Invoice'), name: 'renamed.pdf');

        $this->assertPart($this->bodies[0], 'name="file"; filename="invoice.pdf"', 'Invoice');
        $this->assertStringContainsString('filename="renamed.pdf"', $this->bodies[1]);
    }

    public function test_a_file_that_cannot_be_read_throws_before_sending(): void
    {
        Http::fake();

        try {
            Monday::files()->addToColumn(10, 'files', $this->directory.'/missing.pdf');
            $this->fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame("Can't read the file at {$this->directory}/missing.pdf.", $e->getMessage());
        }

        try {
            Monday::files()->addToColumn(10, 'files', 123);
            $this->fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Pass a file path', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_upload_errors_throw(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['errors' => [[
            'message' => 'The selected column is invalid, the column type should be file',
            'extensions' => ['code' => 'InvalidColumnTypeException'],
        ]]])]);

        try {
            Monday::files()->addToColumn(10, 'name', $this->file('report.pdf', 'x'));
            $this->fail('Expected an exception.');
        } catch (MondayException $e) {
            $this->assertSame('InvalidColumnTypeException', $e->errorCode());
        }
    }

    public function test_a_missing_file_in_the_response_throws(): void
    {
        Monday::fake(['add_file_to_column' => ['add_file_to_column' => null]]);

        $this->expectException(MondayException::class);
        $this->expectExceptionMessage('monday.com returned no file for add_file_to_column.');

        Monday::files()->addToColumn(10, 'files', $this->file('report.pdf', 'x'));
    }

    public function test_rate_limited_uploads_are_sent_again_with_the_whole_file(): void
    {
        Sleep::fake();
        Http::fake(function (Request $request) {
            $this->bodies[] = $request->body();

            return count($this->bodies) === 1
                ? Http::response(['errors' => [['message' => 'Rate limit']]], 429, ['Retry-After' => '2'])
                : Http::response(['data' => ['add_file_to_column' => self::asset()]]);
        });

        Monday::files()->addToColumn(10, 'files', $this->file('report.pdf', 'PDF contents'));

        $this->assertCount(2, $this->bodies);
        $this->assertStringContainsString("\r\n\r\nPDF contents\r\n", $this->bodies[1]);
        Sleep::assertSleptTimes(1);
    }

    public function test_for_item_returns_every_file_or_only_some_columns(): void
    {
        $fake = Monday::fake(['assets' => ['items' => [['assets' => [self::asset()]]]]]);

        $this->assertSame(['report.pdf'], Monday::files()->forItem(10)->pluck('name')->all());
        Monday::files()->forItem(10, ['files', 'contracts']);

        $fake->assertSent(fn (string $query, array $variables) => str_contains($query, 'assets (assets_source: all)')
            && $variables === ['ids' => ['10']]);
        $fake->assertSent(fn (string $query, array $variables) => str_contains($query, 'assets (assets_source: columns, column_ids: $columns)')
            && $variables === ['ids' => ['10'], 'columns' => ['files', 'contracts']]);
    }

    public function test_find_returns_a_file_or_null(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['assets' => [self::asset()]]])
            ->push(['data' => ['assets' => []]]);

        $this->assertSame('report.pdf', Monday::files()->find(99)->name);
        $this->assertNull(Monday::files()->find(404));

        Http::assertSent(fn (Request $request) => $request['variables'] === ['ids' => ['99']]);
    }

    public function test_updates_include_their_files(): void
    {
        Monday::fake(['updates' => ['updates' => [[
            'id' => '1', 'item_id' => '10', 'body' => 'See attached', 'text_body' => 'See attached',
            'assets' => [self::asset()],
            'replies' => [['id' => '2', 'body' => 'Thanks', 'assets' => []]],
        ]]]]);

        $update = Monday::updates()->find(1);

        $this->assertSame(['report.pdf'], $update->files->pluck('name')->all());
        $this->assertTrue($update->replies[0]->files->isEmpty());
    }

    public function test_uploads_work_with_the_fake(): void
    {
        $fake = Monday::fake(['add_file_to_column' => ['add_file_to_column' => self::asset()]]);

        $this->assertSame('99', Monday::files()->addToColumn(10, 'files', $this->file('report.pdf', 'x'))->id);

        // The fake records the file name as the file variable.
        $fake->assertSent(fn (string $query, array $variables) => $variables === ['item' => '10', 'column' => 'files', 'file' => 'report.pdf']);
    }

    /**
     * The multipart body has a part with this disposition and contents.
     * Guzzle 7 gives each part a Content-Length header and Guzzle 8 doesn't,
     * so any headers may come between them.
     */
    private function assertPart(string $body, string $disposition, string $contents): void
    {
        $this->assertMatchesRegularExpression(
            '/Content-Disposition: form-data; '.preg_quote($disposition, '/').'\r\n(?:[^\r\n]+\r\n)*\r\n'.preg_quote($contents, '/').'\r\n/',
            $body,
        );
    }

    private function fakeUpload(string $mutation): void
    {
        Http::fake(function (Request $request) use ($mutation) {
            // Read the body now: the file's stream is closed after the upload.
            $this->bodies[] = $request->body();

            return Http::response(['data' => [$mutation => self::asset()]]);
        });
    }

    private function file(string $name, string $contents): string
    {
        File::put($path = "{$this->directory}/{$name}", $contents);

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private static function asset(): array
    {
        return [
            'id' => '99',
            'name' => 'report.pdf',
            'url' => 'https://acme.monday.com/protected_static/1/resources/99/report.pdf',
            'public_url' => 'https://files.example.com/report.pdf?expires=3600',
            'file_extension' => '.pdf',
            'file_size' => 12,
            'created_at' => '2027-01-01T10:00:00Z',
            'uploaded_by' => ['id' => '7'],
        ];
    }
}
