<?php

namespace App\Services;

use Google\Service\Sheets\ValueRange;
use Google_Client;
use Google_Service_Sheets;

class GoogleSheetService
{
    protected $client;
    protected $sheetService;
    protected $spreadsheetId;

    public function __construct()
    {
        $this->spreadsheetId = config('services.google.sheet_id');

        $this->client = new Google_Client();
        $this->client->setAuthConfig(storage_path('app/google/service-account.json'));
        $this->client->addScope(Google_Service_Sheets::SPREADSHEETS);

        $this->sheetService = new Google_Service_Sheets($this->client);
    }

    public function getSheetValues($range)
    {
        $response = $this->sheetService->spreadsheets_values->get($this->spreadsheetId, $range);
        return $response->getValues();
    }

    public function appendRow($range, array $values)
    {
        $cleanedRow = array_map(function($val) {
            return is_null($val) ? '' : trim((string) $val);
        }, $values);

        $body = new \Google_Service_Sheets_ValueRange([
            'values' => [$cleanedRow]
        ]);

        $params = [
            'valueInputOption' => 'RAW',
            'insertDataOption' => 'INSERT_ROWS'
        ];

        return $this->sheetService->spreadsheets_values->append(
            $this->spreadsheetId,
            $range,
            $body,
            $params
        );
    }
}
