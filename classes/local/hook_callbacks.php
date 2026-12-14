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

namespace local_examguard\local;

use context_course;
use core\hook\output\before_standard_top_of_body_html_generation;
use core\notification;
use local_examguard\manager;

/**
 * Hook callbacks for local_examguard.
 * @package    local_examguard
 * @copyright  2024 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Leon Stringer <leon.stringer@ucl.ac.uk>
 */
class hook_callbacks {
    /**
     * Function to add notification to the top of the page if the exam is in
     * progress.
     *
     * @param before_standard_top_of_body_html_generation $hook
     * @return void
     */
    public static function before_standard_top_of_body_html_generation(before_standard_top_of_body_html_generation $hook): void {
        global $PAGE, $USER;

        // Check if the current page is a course view page or a module view page.
        if (
            (str_contains($PAGE->pagetype, 'course-view') || preg_match('/mod-(.+?)-view/', $PAGE->pagetype))
            && $PAGE->course->id != SITEID
        ) {
            try {
                // Exam guard is enabled.
                if (get_config('local_examguard', 'enabled')) {
                    // Do nothing if the current user is not an editing role, e.g. student. Site admins always see the banner.
                    $issiteadmin = is_siteadmin();
                    if (!$issiteadmin && !manager::user_has_an_editing_role($PAGE->course->id, $USER->id)) {
                        return;
                    }

                    // Ban course editing if the exam is in progress / release course editing if the exam is finished.
                    [$editingbanned, $activeexamactivities] = manager::check_course_exam_status($PAGE->course->id);

                    // Add notification if a course editing is banned.
                    if ($editingbanned) {
                        // Catch editing users who were not banned when the ban started, e.g. enrolled mid-exam.
                        // Site admins bypass role restrictions, so they keep editing and get no role.
                        if (!$issiteadmin) {
                            $coursecontext = context_course::instance($PAGE->course->id);
                            role_assign(manager::get_examguard_roleid(), $USER->id, $coursecontext->id);
                        }
                        manager::show_notfication_banner($activeexamactivities);

                        // Show extend time button if applicable.
                        $renderer = $PAGE->get_renderer('local_examguard');
                        $PAGE->add_header_action($renderer->render_extend_time_button());
                    }

                    // Load course hide warning JS on course view pages.
                    if (str_contains($PAGE->pagetype, 'course-view')) {
                        $scheduledcmids = manager::get_future_examactivity_cmids($PAGE->course);
                        if (!empty($scheduledcmids)) {
                            $PAGE->requires->js_call_amd(
                                'local_examguard/course_hide_warning',
                                'init',
                                [$scheduledcmids]
                            );
                        }
                    }
                }
            } catch (\Exception $e) {
                notification::add($e->getMessage(), notification::ERROR);
            }
        }
    }
}
