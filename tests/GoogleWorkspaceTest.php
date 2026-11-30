<?php

namespace Koderia\GoogleWorkspace\Tests;

use Google\Client as GoogleClient;
use Google\Service\Calendar;
use Google\Service\Classroom;
use Google\Service\Directory;
use Google\Service\Drive;
use Koderia\GoogleWorkspace\GoogleWorkspace;
use Koderia\GoogleWorkspace\Services\CalendarService;
use Koderia\GoogleWorkspace\Services\ClassroomService;
use Koderia\GoogleWorkspace\Services\DirectoryService;
use Koderia\GoogleWorkspace\Services\DriveService;
use Mockery;
use Tests\TestCase;

class GoogleWorkspaceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_directory_change_password_patches_user(): void
    {
        $mockUsersResource = Mockery::mock(Directory\Resource\Users::class);
        $mockUsersResource->shouldReceive('patch')
            ->once()
            ->withArgs(function (string $email, Directory\User $user) {
                return $email === 'student@example.edu.ng'
                    && $user->getPassword() === 'NewSecurePass123!'
                    && $user->getChangePasswordAtNextLogin() === true;
            })
            ->andReturn(new Directory\User(['primaryEmail' => 'student@example.edu.ng']));

        $mockDirectory = Mockery::mock(Directory::class);
        $mockDirectory->users = $mockUsersResource;

        $service = new DirectoryService(new GoogleClient(), false, $mockDirectory);
        $result = $service->changePassword('student@example.edu.ng', 'NewSecurePass123!', true);

        $this->assertTrue($result);
    }

    public function test_directory_suspend_and_unsuspend_user(): void
    {
        $mockUsersResource = Mockery::mock(Directory\Resource\Users::class);
        $mockUsersResource->shouldReceive('patch')
            ->once()
            ->withArgs(fn($email, Directory\User $user) => $email === 'user@example.com' && $user->getSuspended() === true)
            ->andReturn(new Directory\User());

        $mockUsersResource->shouldReceive('patch')
            ->once()
            ->withArgs(fn($email, Directory\User $user) => $email === 'user@example.com' && $user->getSuspended() === false)
            ->andReturn(new Directory\User());

        $mockDirectory = Mockery::mock(Directory::class);
        $mockDirectory->users = $mockUsersResource;

        $service = new DirectoryService(new GoogleClient(), false, $mockDirectory);

        $this->assertTrue($service->suspendUser('user@example.com'));
        $this->assertTrue($service->unsuspendUser('user@example.com'));
    }

    public function test_directory_sign_out_and_group_membership(): void
    {
        $mockUsersResource = Mockery::mock(Directory\Resource\Users::class);
        $mockUsersResource->shouldReceive('signOut')->once()->with('user@example.com');

        $mockMembersResource = Mockery::mock(Directory\Resource\Members::class);
        $mockMembersResource->shouldReceive('insert')->once()->andReturn(new Directory\Member());
        $mockMembersResource->shouldReceive('delete')->once()->with('group@example.com', 'user@example.com');

        $mockDirectory = Mockery::mock(Directory::class);
        $mockDirectory->users = $mockUsersResource;
        $mockDirectory->members = $mockMembersResource;

        $service = new DirectoryService(new GoogleClient(), false, $mockDirectory);

        $this->assertTrue($service->signOutUser('user@example.com'));
        $this->assertTrue($service->addMemberToGroup('user@example.com', 'group@example.com'));
        $this->assertTrue($service->removeMemberFromGroup('user@example.com', 'group@example.com'));
    }

    public function test_classroom_create_course_and_enroll_student_and_teacher(): void
    {
        $mockCourses = Mockery::mock(Classroom\Resource\Courses::class);
        $mockCourses->shouldReceive('create')->once()->andReturn(new Classroom\Course([
            'id'   => 'course_101',
            'name' => 'CSC 101',
        ]));

        $mockStudents = Mockery::mock(Classroom\Resource\CoursesStudents::class);
        $mockStudents->shouldReceive('create')->once()->andReturn(new Classroom\Student(['userId' => 'student@example.com']));

        $mockTeachers = Mockery::mock(Classroom\Resource\CoursesTeachers::class);
        $mockTeachers->shouldReceive('create')->once()->andReturn(new Classroom\Teacher(['userId' => 'lecturer@example.com']));

        $mockClassroom = Mockery::mock(Classroom::class);
        $mockClassroom->courses = $mockCourses;
        $mockClassroom->courses_students = $mockStudents;
        $mockClassroom->courses_teachers = $mockTeachers;

        $service = new ClassroomService(new GoogleClient(), false, $mockClassroom);

        $course = $service->createCourse('CSC 101', '2026/2027');
        $this->assertInstanceOf(Classroom\Course::class, $course);
        $this->assertEquals('course_101', $course->getId());
        $this->assertInstanceOf(Classroom\Student::class, $service->addStudent('course_101', 'student@example.com'));
        $this->assertInstanceOf(Classroom\Teacher::class, $service->addTeacher('course_101', 'lecturer@example.com'));
    }

    public function test_calendar_create_meet_event_returns_hangout_link(): void
    {
        $createdEvent = new Calendar\Event(['hangoutLink' => 'https://meet.google.com/abc-defg-hij']);

        $mockEvents = Mockery::mock(Calendar\Resource\Events::class);
        $mockEvents->shouldReceive('insert')->once()->andReturn($createdEvent);

        $mockCalendar = Mockery::mock(Calendar::class);
        $mockCalendar->events = $mockEvents;

        $service = new CalendarService(new GoogleClient(), 'Africa/Lagos', false, $mockCalendar);
        $link = $service->createMeetEvent('Senate Meeting', '2026-12-01', '10:00', 60, ['dean@example.com']);

        $this->assertEquals('https://meet.google.com/abc-defg-hij', $link);
    }

    public function test_drive_create_folder_and_share_file(): void
    {
        $mockFiles = Mockery::mock(Drive\Resource\Files::class);
        $mockFiles->shouldReceive('create')->once()->andReturn(new Drive\DriveFile(['id' => 'folder_123', 'name' => 'Transcripts']));

        $mockPermissions = Mockery::mock(Drive\Resource\Permissions::class);
        $mockPermissions->shouldReceive('create')->once()->andReturn(new Drive\Permission(['id' => 'perm_1']));

        $mockDrive = Mockery::mock(Drive::class);
        $mockDrive->files = $mockFiles;
        $mockDrive->permissions = $mockPermissions;

        $service = new DriveService(new GoogleClient(), false, $mockDrive);

        $folder = $service->createFolder('Transcripts');
        $this->assertInstanceOf(Drive\DriveFile::class, $folder);
        $this->assertEquals('folder_123', $folder->getId());
        $this->assertInstanceOf(Drive\Permission::class, $service->shareFile('folder_123', 'admin@example.com', 'writer'));
    }

    public function test_workspace_acting_as_updates_client_subject(): void
    {
        $mockClient = Mockery::mock(GoogleClient::class);
        $mockClient->shouldReceive('setSubject')->once()->with('lecturer@example.com');

        $workspace = new GoogleWorkspace(['logging' => false], $mockClient);

        $this->assertTrue($workspace->isReady());
        $this->assertSame($workspace, $workspace->actingAs('lecturer@example.com'));
    }
}
