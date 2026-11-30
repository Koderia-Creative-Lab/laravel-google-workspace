<?php

namespace Koderia\GoogleWorkspace\Services;

use Google\Client as GoogleClient;
use Google\Service\Calendar;
use Illuminate\Support\Facades\Log;
use Throwable;

class CalendarService
{
    protected Calendar $service;

    public function __construct(
        protected GoogleClient $client,
        protected string $timezone = 'UTC',
        protected bool $logging = true,
        ?Calendar $service = null
    ) {
        $this->service = $service ?? new Calendar($this->client);
    }

    /**
     * Create a Google Calendar event with an auto-generated Google Meet link.
     */
    public function createMeetEvent(
        string $title,
        string $date,
        string $time,
        int $durationMinutes = 30,
        array $attendeeEmails = [],
        string $calendarId = 'primary',
        ?string $timezone = null
    ): ?string {
        try {
            $tz = new \DateTimeZone($timezone ?? $this->timezone);
            $start = new \DateTime("{$date} {$time}", $tz);
            $end = (clone $start)->modify("+{$durationMinutes} minutes");

            $eventData = [
                'summary' => $title,
                'start'   => ['dateTime' => $start->format(\DateTimeInterface::RFC3339)],
                'end'     => ['dateTime' => $end->format(\DateTimeInterface::RFC3339)],
                'conferenceData' => [
                    'createRequest' => [
                        'requestId'             => uniqid('meet_', true),
                        'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                    ],
                ],
            ];

            if (!empty($attendeeEmails)) {
                $eventData['attendees'] = array_map(fn($email) => ['email' => $email], $attendeeEmails);
            }

            $event = new Calendar\Event($eventData);
            $created = $this->service->events->insert($calendarId, $event, ['conferenceDataVersion' => 1]);

            return $created->getHangoutLink();
        } catch (Throwable $e) {
            $this->logError("Google Calendar createMeetEvent error: {$e->getMessage()}");
            return null;
        }
    }

    public function listEvents(string $calendarId = 'primary', array $params = []): array
    {
        try {
            $response = $this->service->events->listEvents($calendarId, $params);
            return $response->getItems() ?? [];
        } catch (Throwable $e) {
            $this->logError("Google Calendar listEvents error: {$e->getMessage()}");
            return [];
        }
    }

    public function deleteEvent(string $eventId, string $calendarId = 'primary'): bool
    {
        try {
            $this->service->events->delete($calendarId, $eventId);
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Calendar deleteEvent error [{$eventId}]: {$e->getMessage()}");
            return false;
        }
    }

    protected function logError(string $message): void
    {
        if ($this->logging) {
            Log::error($message);
        }
    }
}
