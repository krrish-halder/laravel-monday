<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Asset;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Support\Arr;
use SplFileInfo;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class Files
{
    public const FIELDS = 'id name url public_url file_extension file_size created_at uploaded_by { id }';

    public function __construct(private readonly MondayClient $client) {}

    /**
     * Upload a file to an item's file column. The column keeps its other files.
     *
     * @param  string|SplFileInfo|resource  $file  A path, an UploadedFile from a request, or an open stream such as Storage::readStream().
     * @param  string|null  $name  The file name monday.com shows. Needed for streams.
     */
    public function addToColumn(int|string $itemId, string $columnId, mixed $file, ?string $name = null): Asset
    {
        return $this->upload(
            'add_file_to_column',
            'mutation ($item: ID!, $column: String!, $file: File!) {
                add_file_to_column (item_id: $item, column_id: $column, file: $file) { '.self::FIELDS.' }
            }',
            ['item' => (string) $itemId, 'column' => $columnId],
            $file,
            $name,
        );
    }

    /**
     * Attach a file to an update or a reply.
     *
     * @param  string|SplFileInfo|resource  $file  A path, an UploadedFile from a request, or an open stream such as Storage::readStream().
     * @param  string|null  $name  The file name monday.com shows. Needed for streams.
     */
    public function addToUpdate(int|string $updateId, mixed $file, ?string $name = null): Asset
    {
        return $this->upload(
            'add_file_to_update',
            'mutation ($update: ID!, $file: File!) {
                add_file_to_update (update_id: $update, file: $file) { '.self::FIELDS.' }
            }',
            ['update' => (string) $updateId],
            $file,
            $name,
        );
    }

    /**
     * The files on an item: in its file columns, its files gallery and its
     * updates. Pass column IDs to get only the files in those columns.
     *
     * @param  array<string>  $columnIds
     * @return Collection<int, Asset>
     */
    public function forItem(int|string $itemId, array $columnIds = []): Collection
    {
        $data = $columnIds === []
            ? $this->client->query(
                'query ($ids: [ID!]) { items (ids: $ids) { assets (assets_source: all) { '.self::FIELDS.' } } }',
                ['ids' => [(string) $itemId]],
            )
            : $this->client->query(
                'query ($ids: [ID!], $columns: [String]) { items (ids: $ids) { assets (assets_source: columns, column_ids: $columns) { '.self::FIELDS.' } } }',
                ['ids' => [(string) $itemId], 'columns' => array_values($columnIds)],
            );

        return collect(Arr::rows($data['items'][0]['assets'] ?? null))->map(fn (array $asset) => Asset::fromArray($asset))->values();
    }

    /**
     * The file with this ID, or null if there's no such file or you can't see it.
     */
    public function find(int|string $id): ?Asset
    {
        $asset = $this->client->query(
            'query ($ids: [ID!]!) { assets (ids: $ids) { '.self::FIELDS.' } }',
            ['ids' => [(string) $id]],
        )['assets'][0] ?? null;

        return is_array($asset) ? Asset::fromArray($asset) : null;
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function upload(string $name, string $mutation, array $variables, mixed $file, ?string $fileName): Asset
    {
        [$stream, $fileName] = $this->open($file, $fileName);

        try {
            $asset = $this->client->upload($mutation, $variables, $stream, $fileName)[$name] ?? null;
        } finally {
            if ($stream !== $file && is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! is_array($asset)) {
            throw new MondayException("monday.com returned no file for {$name}.");
        }

        return Asset::fromArray($asset);
    }

    /**
     * @return array{0: resource, 1: string}
     */
    private function open(mixed $file, ?string $name): array
    {
        if (is_resource($file)) {
            if (blank($name)) {
                throw new InvalidArgumentException('Pass a file name for the stream, such as name: \'report.pdf\'.');
            }

            return [$file, $name];
        }

        if (! is_string($file) && ! $file instanceof SplFileInfo) {
            throw new InvalidArgumentException('Pass a file path, an SplFileInfo such as an UploadedFile, or an open stream.');
        }

        $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;
        $stream = is_file($path) && is_readable($path) ? @fopen($path, 'r') : false;

        if ($stream === false) {
            throw new InvalidArgumentException("Can't read the file at {$path}.");
        }

        $name ??= $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($path);

        return [$stream, $name];
    }
}
