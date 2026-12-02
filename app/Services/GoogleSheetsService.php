<?php

namespace App\Services;

use App\Exceptions\SheetSyncException;
use Google\Client;
use Google\Service\Sheets;
use Throwable;

class GoogleSheetsService
{
    private ?Sheets $sheets = null;

    /**
     * @throws SheetSyncException
     */
    public function resolveSpreadsheetId(string $spreadsheet): string
    {
        $spreadsheet = trim($spreadsheet);

        if (preg_match('#/spreadsheets/d/([a-zA-Z0-9-_]+)#', $spreadsheet, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('#^[a-zA-Z0-9-_]+$#', $spreadsheet) === 1) {
            return $spreadsheet;
        }

        throw new SheetSyncException(
            "Unable to resolve a spreadsheet ID from [{$spreadsheet}]. Pass a Google Sheets URL or spreadsheet ID.",
        );
    }

    /**
     * @return list<string>
     *
     * @throws SheetSyncException
     */
    public function fetchTabNames(string $spreadsheetId): array
    {
        try {
            $spreadsheet = $this->sheets()->spreadsheets->get($spreadsheetId, [
                'fields' => 'sheets.properties.title',
            ]);

            $names = [];

            foreach ($spreadsheet->getSheets() ?? [] as $sheet) {
                $title = $sheet->getProperties()?->getTitle();

                if (is_string($title) && $title !== '') {
                    $names[] = $title;
                }
            }

            return $names;
        } catch (SheetSyncException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new SheetSyncException(
                "Failed to fetch tab names from Google Sheet [{$spreadsheetId}]: {$exception->getMessage()}",
                previous: $exception,
            );
        }
    }

    /**
     * @return array<int, array<int, mixed>>
     *
     * @throws SheetSyncException
     */
    public function fetchTabRows(string $spreadsheetId, string $tabName): array
    {
        try {
            $response = $this->sheets()->spreadsheets_values->get(
                $spreadsheetId,
                $tabName,
            );

            return $response->getValues() ?? [];
        } catch (SheetSyncException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new SheetSyncException(
                "Failed to fetch rows from Google Sheet [{$spreadsheetId}] tab [{$tabName}]: {$exception->getMessage()}",
                previous: $exception,
            );
        }
    }

    /**
     * @throws SheetSyncException
     */
    public function sheets(): Sheets
    {
        if ($this->sheets instanceof Sheets) {
            return $this->sheets;
        }

        $credentialsPath = $this->credentialsPath();

        if (! is_file($credentialsPath)) {
            throw new SheetSyncException(
                "Google Sheets credentials file not found at [{$credentialsPath}].",
            );
        }

        $client = new Client;
        $client->setAuthConfig($credentialsPath);
        $client->setScopes([Sheets::SPREADSHEETS_READONLY]);

        return $this->sheets = new Sheets($client);
    }

    private function credentialsPath(): string
    {
        $path = (string) config('services.google.credentials_path');

        return base_path($path);
    }
}
