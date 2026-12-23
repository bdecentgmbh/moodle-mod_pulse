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

/**
 * Tests of the web services of mod_pulse.
 *
 * @package   mod_pulse
 * @copyright 2026, bdecent gmbh bdecent.de
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pulse;

/**
 * Tests of the web services of mod_pulse: applying a preset and marking an activity as complete.
 *
 * @covers \mod_pulse\external
 */
final class external_test extends \advanced_testcase {
    /** @var \stdClass Course of the teacher. */
    private $coursea;

    /** @var \stdClass Course without the teacher. */
    private $courseb;

    /** @var \stdClass Editing teacher of course A. */
    private $teacher;

    /** @var \stdClass Student of course A. */
    private $student;

    /** @var int ID of an enabled preset. */
    private $presetid;

    /**
     * Create the courses, the users and the presets.
     */
    public function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->coursea = $generator->create_course(['enablecompletion' => 1], ['createsections' => true]);
        $this->courseb = $generator->create_course(['enablecompletion' => 1], ['createsections' => true]);
        $this->teacher = $generator->create_and_enrol($this->coursea, 'editingteacher');
        $this->student = $generator->create_and_enrol($this->coursea, 'student');

        // Basic creates the presets only for a logged-in user.
        $this->setAdminUser();
        $DB->delete_records('pulse_presets');
        preset::pulse_create_presets();
        $this->presetid = (int) $DB->get_field_sql('SELECT MIN(id) FROM {pulse_presets} WHERE status = 1');
    }

    /**
     * Form data of the "save" method of a preset, as the preset modal sends it.
     *
     * @param int $courseid Course ID the client sends.
     * @param array $extra Further fields.
     * @return string
     */
    private function preset_formdata(int $courseid, array $extra = []): string {
        // Moodle 4.5 sets arg_separator.output to "&amp;", the browser sends "&".
        return http_build_query([
            'presetid' => $this->presetid, 'courseid' => $courseid, 'section' => 0, 'importmethod' => 'save', 'name' => 'Planted',
        ] + $extra, '', '&');
    }

    /**
     * Fields that tie the activity to another course are ignored: it is created in the course of the context.
     */
    public function test_apply_presets_ignores_course_fields(): void {
        global $DB;
        $this->setUser($this->teacher);
        $context = \context_course::instance($this->coursea->id);

        $formdata = $this->preset_formdata($this->courseb->id, ['course' => $this->courseb->id, 'idnumber' => 'PLANTED']);
        $result = json_decode(external::apply_presets($context->id, $formdata));

        $pulse = $DB->get_record('pulse', ['id' => $result->pulseid], '*', MUST_EXIST);
        $this->assertEquals('Planted', $pulse->name);
        $this->assertEquals($this->coursea->id, $pulse->course);
        $cm = get_coursemodule_from_instance('pulse', $pulse->id, 0, false, MUST_EXIST);
        $this->assertEquals($this->coursea->id, $cm->course);
        $this->assertNotEquals('PLANTED', $cm->idnumber);
        $this->assertEquals(
            $this->coursea->id,
            $DB->get_field('course_sections', 'course', ['id' => $cm->section])
        );
        $this->assertFalse($DB->record_exists('pulse', ['course' => $this->courseb->id]));
    }

    /**
     * A course the user cannot manage is refused.
     */
    public function test_apply_presets_other_course(): void {
        global $DB;
        $this->setUser($this->teacher);
        $context = \context_course::instance($this->courseb->id);

        try {
            external::apply_presets($context->id, $this->preset_formdata($this->courseb->id));
            $this->fail('Exception expected');
        } catch (\require_login_exception $e) {
            $this->assertFalse($DB->record_exists('pulse', []));
        }
    }

    /**
     * A user who may not add activities is refused.
     */
    public function test_apply_presets_without_capability(): void {
        global $DB;
        $this->setUser($this->student);
        $context = \context_course::instance($this->coursea->id);

        try {
            external::apply_presets($context->id, $this->preset_formdata($this->coursea->id));
            $this->fail('Exception expected');
        } catch (\required_capability_exception $e) {
            $this->assertFalse($DB->record_exists('pulse', []));
        }
    }

    /**
     * An unknown or disabled preset is refused.
     */
    public function test_apply_presets_invalid_preset(): void {
        global $DB;
        $this->setUser($this->teacher);
        $context = \context_course::instance($this->coursea->id);
        $DB->set_field('pulse_presets', 'status', 0, ['id' => $this->presetid]);

        $this->expectException(\moodle_exception::class);
        external::apply_presets($context->id, $this->preset_formdata($this->coursea->id));
    }

    /**
     * Create a pulse activity with completion tracking.
     *
     * @param \stdClass $course Course.
     * @param int $completionself Self-completion enabled.
     * @return \stdClass Course module.
     */
    private function create_pulse(\stdClass $course, int $completionself): \stdClass {
        $this->setAdminUser();
        $pulse = $this->getDataGenerator()->create_module('pulse', [
            'course' => $course->id, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionself' => $completionself,
        ], []);
        return get_coursemodule_from_instance('pulse', $pulse->id, 0, false, MUST_EXIST);
    }

    /**
     * An enrolled user marks an activity with self-completion as complete.
     */
    public function test_manual_completion(): void {
        global $DB;
        $cm = $this->create_pulse($this->coursea, 1);
        $this->setUser($this->student);

        $result = external::manual_completion($cm->id);

        $this->assertNotEmpty($result['message']);
        $this->assertEquals(1, $DB->get_field(
            'pulse_completion',
            'selfcompletion',
            ['userid' => $this->student->id, 'pulseid' => $cm->instance]
        ));
        $completion = new \completion_info($this->coursea);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $this->student->id)->completionstate);
    }

    /**
     * An activity in a course the user is not enrolled in is refused.
     */
    public function test_manual_completion_other_course(): void {
        global $DB;
        $cm = $this->create_pulse($this->courseb, 1);
        $this->setUser($this->student);

        try {
            external::manual_completion($cm->id);
            $this->fail('Exception expected');
        } catch (\require_login_exception $e) {
            $this->assertFalse($DB->record_exists('pulse_completion', ['userid' => $this->student->id]));
        }
    }

    /**
     * An activity without self-completion is refused before anything is written.
     */
    public function test_manual_completion_not_enabled(): void {
        global $DB;
        $cm = $this->create_pulse($this->coursea, 0);
        $this->setUser($this->student);

        try {
            external::manual_completion($cm->id);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertEquals('selfcompletionnotenabled', $e->errorcode);
            $this->assertFalse($DB->record_exists('pulse_completion', ['userid' => $this->student->id]));
        }
    }

    /**
     * An unknown course module is refused.
     */
    public function test_manual_completion_unknown_module(): void {
        $this->setUser($this->student);
        $this->expectException(\dml_missing_record_exception::class);
        external::manual_completion(999999);
    }
}
