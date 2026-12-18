<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_scheduler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for scheduler activity duplication.
 *
 * @package    mod_scheduler
 * @copyright  2011 Henning Bostelmann and others (see README.txt)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @group mod_scheduler
 * @covers \backup_scheduler_activity_structure_step
 * @covers \restore_scheduler_activity_structure_step
 */
#[CoversClass(\backup_scheduler_activity_structure_step::class)]
#[CoversClass(\restore_scheduler_activity_structure_step::class)]
#[Group('mod_scheduler')]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Load the backup and restore infrastructure.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;

        parent::setUpBeforeClass();

        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/course/lib.php');
    }

    /**
     * Provides group settings and expected duplication behavior.
     *
     * @return array
     */
    public static function duplicate_group_settings_provider(): array {
        return [
                'group creation disabled' => [0, 0, false],
                'create group immediately' => [1, 0, true],
                'create group on first booking' => [2, 0, false],
                'single-person slot' => [1, 1, false],
        ];
    }

    /**
     * Tests that duplication preserves slot details and teacher assignments,
     * handles generated groups independently, and excludes bookings.
     *
     * @param int $groupcreation
     * @param int $exclusivity
     * @param bool $expectnewgroup
     *
     * @return void
     * @throws \dml_exception
     *
     * @dataProvider duplicate_group_settings_provider
     * @throws \coding_exception
     * @throws \core\exception\coding_exception
     * @throws \core\exception\moodle_exception
     */
    #[DataProvider('duplicate_group_settings_provider')]
    public function test_duplicate_with_copying_slots(
        int $groupcreation,
        int $exclusivity,
        bool $expectnewgroup,
    ): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $teacher = $generator->create_user();

        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->enrol_user($student->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member([
                'groupid' => $group->id,
                'userid' => $student->id,
        ]);

        // Create a scheduler with one booked slot.
        $scheduler = $generator->create_module(
            'scheduler',
            [
                        'course' => $course->id,
                        'copyslotsonduplicate' => 1,
                        'groupcreation' => $groupcreation,
                ],
            [
                        'slottimes' => [time() + DAYSECS],
                        'slotteachers' => [$teacher->id],
                        'slotstudents' => [[$student->id]],
                        'slotexclusivity' => [$exclusivity],
                ]
        );

        $originalslot = $DB->get_record('scheduler_slots', ['schedulerid' => $scheduler->id], '*', MUST_EXIST);

        $DB->set_field('scheduler_slots', 'coursegroupid', $group->id, ['id' => $originalslot->id]);

        $this->assertEquals(1, $DB->count_records('scheduler_appointment', ['slotid' => $originalslot->id]));

        $actions = \core_courseformat\formatactions::cm($course);

        if (method_exists($actions, 'duplicate')) {
            $duplicatecm = $actions->duplicate($scheduler->cmid);
        } else {
            $cm = get_fast_modinfo($course)->get_cm($scheduler->cmid);
            $duplicatecm = duplicate_module($course, $cm);
        }

        $this->assertNotNull($duplicatecm);

        $duplicateid = (int) $duplicatecm->instance;

        // A separate Scheduler was created.
        $this->assertNotEquals($scheduler->id, $duplicateid);

        // The duplicate contains one slot.
        $this->assertEquals(1, $DB->count_records('scheduler_slots', ['schedulerid' => $duplicateid]));

        $copiedslot = $DB->get_record('scheduler_slots', ['schedulerid' => $duplicateid], '*', MUST_EXIST);

        // The copied slot belongs to the new Scheduler.
        $this->assertEquals($duplicateid, $copiedslot->schedulerid);

        // The teacher assignment is preserved.
        $this->assertEquals($teacher->id, $copiedslot->teacherid);
        $this->assertEquals($exclusivity, $copiedslot->exclusivity);

        // Generated groups are independent of the original slot.
        if ($expectnewgroup) {
            $this->assertGreaterThan(0, (int) $copiedslot->coursegroupid);
            $this->assertNotEquals($group->id, $copiedslot->coursegroupid);

            $copiedgroup = $DB->get_record(
                'groups',
                ['id' => $copiedslot->coursegroupid],
                '*',
                MUST_EXIST
            );

            $this->assertEquals($course->id, $copiedgroup->courseid);
            $this->assertEquals(
                0,
                $DB->count_records('groups_members', ['groupid' => $copiedgroup->id])
            );
        } else {
            $this->assertEquals(0, (int) $copiedslot->coursegroupid);
        }

        // The original slot's assignments remain unchanged.
        $unchangedslot = $DB->get_record('scheduler_slots', ['id' => $originalslot->id], '*', MUST_EXIST);

        $this->assertEquals($scheduler->id, $unchangedslot->schedulerid);
        $this->assertEquals($teacher->id, $unchangedslot->teacherid);
        $this->assertEquals($group->id, $unchangedslot->coursegroupid);

        $this->assertTrue($DB->record_exists('groups_members', [
                'groupid' => $group->id,
                'userid' => $student->id,
        ]));

        // The original booking remains.
        $this->assertEquals(1, $DB->count_records('scheduler_appointment', ['slotid' => $originalslot->id]));

        // The copied slot is a separate record with the same scheduling details.
        $this->assertNotEquals($originalslot->id, $copiedslot->id);
        $this->assertEquals($originalslot->starttime, $copiedslot->starttime);
        $this->assertEquals($originalslot->duration, $copiedslot->duration);
        $this->assertEquals($originalslot->teacherid, $copiedslot->teacherid);
        $this->assertEquals(
            $originalslot->appointmentlocation,
            $copiedslot->appointmentlocation
        );

        // The original booking was not copied.
        $this->assertEquals(0, $DB->count_records('scheduler_appointment', ['slotid' => $copiedslot->id]));
    }
}
