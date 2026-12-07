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
 * Load preset fragments.
 *
 * @package   mod_pulse
 * @copyright 2021, bdecent gmbh bdecent.de
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pulse;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/completionlib.php');

/**
 * Pulse preset external definitions.
 */
class external extends \core_external\external_api {
    /**
     * Create module using selected preset template with the preset configdata.
     *
     * @return void
     */
    public static function apply_presets_parameters() {

        return new \core_external\external_function_parameters(
            [
                'contextid' => new \core_external\external_value(PARAM_INT, 'The context id for the course'),
                'formdata' => new \core_external\external_value(PARAM_RAW, 'The data from the user notes'),
            ]
        );
    }

    /**
     * Service helps to replace the current add module with preset template data.
     *
     * @param int $contextid Id for module/course context.
     * @param string $formdata Custom configurable fields data.
     * @param string $pageparams Current module form data.
     * @return string
     */
    public static function apply_presets(int $contextid, string $formdata, $pageparams = null) {
        global $DB;

        $params = self::validate_parameters(self::apply_presets_parameters(), [
            'contextid' => $contextid,
            'formdata' => $formdata,
        ]);

        $context = \context::instance_by_id($params['contextid']);
        // The fragment API (Apply and customize) has validated the context already and started the output,
        // so require_login() must not run again there.
        if ($pageparams === null) {
            self::validate_context($context);
        }
        // The course comes from the context, never from the form data.
        $coursecontext = $context->get_course_context(false);
        if (!$coursecontext || $coursecontext->instanceid == SITEID) {
            throw new \moodle_exception('invalidcontext');
        }
        require_capability('moodle/course:manageactivities', $coursecontext);
        require_capability('mod/pulse:addinstance', $coursecontext);

        parse_str($params['formdata'], $data);
        $data['courseid'] = (int) $coursecontext->instanceid;

        $presetid = clean_param($data['presetid'] ?? 0, PARAM_INT);
        if (!$DB->record_exists('pulse_presets', ['id' => $presetid, 'status' => 1])) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'pulse_presets');
        }
        foreach ($data as $key => $value) {
            if (strpos($key, 'preseteditor_') !== false) {
                $newkey = str_replace('preseteditor_', '', $key);
                $data[$newkey] = $value;
                unset($data[$key]);
            }
        }

        $preset = new \mod_pulse\preset($presetid, $data['courseid'], $context);
        if ($pageparams !== null) {
            parse_str($pageparams, $modparams);
            $preset->set_modformdata($modparams);
        }
        $result = $preset->apply_presets($data);
        return $result;
    }

    /**
     * Retuns the redirect course url and created pulse id for save method.
     *
     * @return void
     */
    public static function apply_presets_returns() {
        return new \core_external\external_value(PARAM_RAW, 'Count of Page user notes');
    }

    /**
     * Manual completion confirmation configdata.
     *
     * @return void
     */
    public static function manual_completion_parameters() {
        return new \core_external\external_function_parameters(
            [
                'id' => new \core_external\external_value(PARAM_INT, 'The id for the course module id'),
            ]
        );
    }

    /**
     * Activity manual completion.
     *
     * @param int $id course module ID.
     *
     * @return array $message
     */
    public static function manual_completion($id) {
        global $DB, $USER;
        $params = self::validate_parameters(self::manual_completion_parameters(), ['id' => $id]);
        $cm = get_coursemodule_from_id('pulse', $params['id'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/pulse:view', $context);
        $pulse = $DB->get_record('pulse', ['id' => $cm->instance], '*', MUST_EXIST);
        if (empty($pulse->completionself)) {
            throw new \moodle_exception('selfcompletionnotenabled', 'mod_pulse');
        }
        $course = get_course($cm->course);
        $message = '';
        if ($record = $DB->get_record('pulse_completion', ['userid' => $USER->id, 'pulseid' => $cm->instance])) {
            $record->selfcompletion = 1;
            $record->selfcompletiontime = time();
            $record->timemodified = time();
            $result = $DB->update_record('pulse_completion', $record);
        } else {
            $record = new \stdclass();
            $record->userid = $USER->id;
            $record->pulseid = $cm->instance;
            $record->selfcompletion = 1;
            $record->selfcompletiontime = time();
            $record->timemodified = time();
            $result = $DB->insert_record('pulse_completion', $record);
        }
        if ($result) {
            $completion = new \completion_info($course);
            if ($completion->is_enabled($cm) && $pulse->completionself) {
                $completion->update_state($cm, COMPLETION_COMPLETE, $USER->id);
            }
            $message = get_string('completionmessage', 'pulse');
        }
        return [
            'message' => $message,
        ];
    }

    /**
     * Retuns the redirect message for manual completion.
     *
     * @return array message.
     */
    public static function manual_completion_returns() {
        return new \core_external\external_single_structure(
            [
                'message' => new \core_external\external_value(PARAM_TEXT, 'Return message'),
            ]
        );
    }
}
