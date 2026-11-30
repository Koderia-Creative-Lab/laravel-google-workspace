<?php

namespace Koderia\GoogleWorkspace\Services;

use Google\Client as GoogleClient;
use Google\Service\Classroom;
use Illuminate\Support\Facades\Log;
use Throwable;

class ClassroomService
{
    protected Classroom $service;

    public function __construct(
        protected GoogleClient $client,
        protected bool $logging = true,
        ?Classroom $service = null
    ) {
        $this->service = $service ?? new Classroom($this->client);
    }

    public function listCourses(array $params = []): array
    {
        try {
            $response = $this->service->courses->listCourses($params);
            return $response->getCourses() ?? [];
        } catch (Throwable $e) {
            $this->logError("Google Classroom listCourses error: {$e->getMessage()}");
            return [];
        }
    }

    public function createCourse(string $name, string $section, string $ownerId = 'me', string $state = 'ACTIVE'): Classroom\Course|false
    {
        try {
            $course = new Classroom\Course([
                'name'        => $name,
                'section'     => $section,
                'ownerId'     => $ownerId,
                'courseState' => $state,
            ]);

            $created = $this->service->courses->create($course);
            $this->logInfo("Google Classroom course created: {$created->getName()} (ID: {$created->getId()})");
            return $created;
        } catch (Throwable $e) {
            $this->logError("Google Classroom createCourse error: {$e->getMessage()}");
            return false;
        }
    }

    public function archiveCourse(string $courseId): bool
    {
        try {
            $course = new Classroom\Course(['courseState' => 'ARCHIVED']);
            $this->service->courses->patch($courseId, $course, ['updateMask' => 'courseState']);
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Classroom archiveCourse error [{$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    public function deleteCourse(string $courseId): bool
    {
        try {
            $this->service->courses->delete($courseId);
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Classroom deleteCourse error [{$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    public function addStudent(string $courseId, string $studentEmail): Classroom\Student|false
    {
        try {
            $student = new Classroom\Student(['userId' => $studentEmail]);
            $added = $this->service->courses_students->create($courseId, $student);
            $this->logInfo("Student {$studentEmail} enrolled in course {$courseId}.");
            return $added;
        } catch (Throwable $e) {
            $this->logError("Google Classroom addStudent error [{$studentEmail} -> {$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    public function removeStudent(string $courseId, string $studentEmail): bool
    {
        try {
            $this->service->courses_students->delete($courseId, $studentEmail);
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Classroom removeStudent error [{$studentEmail} -> {$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    public function listStudents(string $courseId): array
    {
        try {
            $response = $this->service->courses_students->listCoursesStudents($courseId);
            return $response->getStudents() ?? [];
        } catch (Throwable $e) {
            $this->logError("Google Classroom listStudents error [{$courseId}]: {$e->getMessage()}");
            return [];
        }
    }

    public function addTeacher(string $courseId, string $teacherEmail): Classroom\Teacher|false
    {
        try {
            $teacher = new Classroom\Teacher(['userId' => $teacherEmail]);
            return $this->service->courses_teachers->create($courseId, $teacher);
        } catch (Throwable $e) {
            $this->logError("Google Classroom addTeacher error [{$teacherEmail} -> {$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    public function removeTeacher(string $courseId, string $teacherEmail): bool
    {
        try {
            $this->service->courses_teachers->delete($courseId, $teacherEmail);
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Classroom removeTeacher error [{$teacherEmail} -> {$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    public function createAssignment(
        string $courseId,
        string $title,
        string $description,
        ?string $dueDate = null,
        int $maxPoints = 100
    ): Classroom\CourseWork|false {
        try {
            $payload = [
                'title'       => $title,
                'description' => $description,
                'workType'    => 'ASSIGNMENT',
                'state'       => 'PUBLISHED',
                'maxPoints'   => $maxPoints,
            ];

            if (!empty($dueDate)) {
                $timestamp = strtotime($dueDate);
                if ($timestamp !== false) {
                    $payload['dueDate'] = [
                        'year'  => (int) date('Y', $timestamp),
                        'month' => (int) date('n', $timestamp),
                        'day'   => (int) date('j', $timestamp),
                    ];
                    $payload['dueTime'] = [
                        'hours'   => 23,
                        'minutes' => 59,
                    ];
                }
            }

            $courseWork = new Classroom\CourseWork($payload);
            return $this->service->courses_courseWork->create($courseId, $courseWork);
        } catch (Throwable $e) {
            $this->logError("Google Classroom createAssignment error [{$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    public function createAnnouncement(string $courseId, string $text): Classroom\Announcement|false
    {
        try {
            $announcement = new Classroom\Announcement([
                'text'  => $text,
                'state' => 'PUBLISHED',
            ]);
            return $this->service->courses_announcements->create($courseId, $announcement);
        } catch (Throwable $e) {
            $this->logError("Google Classroom createAnnouncement error [{$courseId}]: {$e->getMessage()}");
            return false;
        }
    }

    protected function logInfo(string $message): void
    {
        if ($this->logging) {
            Log::info($message);
        }
    }

    protected function logError(string $message): void
    {
        if ($this->logging) {
            Log::error($message);
        }
    }
}
