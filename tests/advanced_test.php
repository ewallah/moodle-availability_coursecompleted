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
 * Unit tests for the coursecompleted condition.
 *
 * @package   availability_coursecompleted
 * @copyright iplusacademy (www.iplusacademy.org)
 * @author    Renaat Debleu <info@eWallah.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace availability_coursecompleted;

use availability_coursecompleted\{condition, frontend};
use completion_info;
use core_availability\{tree, info_module, capability_checker};
use core_completion;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the coursecompleted condition.
 *
 * @package   availability_coursecompleted
 * @copyright iplusacademy (www.iplusacademy.org)
 * @author    Renaat Debleu <info@eWallah.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(condition::class)]
#[CoversClass(frontend::class)]
final class advanced_test extends \advanced_testcase {
    /** @var stdClass course. */
    private $course;

    /** @var stdClass cm. */
    private $cm;

    /** @var int userid. */
    private $userid;

    /** @var int compid. */
    private $compid;

    /** @var int teacherid. */
    private $teacherid;

    /** @var stdClass othercourse. */
    private $othercourse;

    /** @var stdClass hiddencourse. */
    private $hiddencourse;

    /**
     * Create course and page.
     */
    public function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria.php');
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
        require_once($CFG->dirroot . '/availability/tests/fixtures/mock_info.php');
        require_once($CFG->dirroot . '/availability/tests/fixtures/mock_info_module.php');
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        // Enable completion, otherwise the data is not written in DB.
        $CFG->enablecompletion = true;
        $CFG->enableavailability = true;
        set_config('enableavailability', true);
        $dg = $this->getDataGenerator();
        $this->course = $dg->create_course(['enablecompletion' => 1]);

        $arr = ['criteriatype' => COMPLETION_CRITERIA_TYPE_SELF];
        $criteria = \completion_criteria::factory($arr);
        $criteriadata = (object) ['id' => $this->course->id, 'criteria_self' => 1];
        $criteria->update_config($criteriadata);
        $course = $dg->create_course(['enablecompletion' => 1]);
        $criteria = \completion_criteria::factory($arr);
        $criteriadata = (object) ['id' => $course->id, 'criteria_self' => 1];
        $criteria->update_config($criteriadata);
        $this->othercourse = $dg->create_course(['enablecompletion' => 1]);
        $criteria = \completion_criteria::factory($arr);
        $criteriadata = (object) ['id' => $this->othercourse->id, 'criteria_self' => 1];
        $criteria->update_config($criteriadata);
        $this->hiddencourse = $dg->create_course(['enablecompletion' => 1, 'visible' => false]);
        $othercourse = $dg->create_course(['enablecompletion' => 1]);

        $this->userid = $dg->create_user()->id;
        $this->compid = $dg->create_user()->id;
        $this->teacherid = $dg->create_user()->id;
        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $dg->enrol_user($this->userid, $this->course->id, $role);
        $dg->enrol_user($this->compid, $this->course->id, $role);

        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $dg->enrol_user($this->teacherid, $this->course->id, $role);
        $dg->enrol_user($this->teacherid, $this->othercourse->id, $role);
        $dg->enrol_user($this->teacherid, $this->hiddencourse->id, $role);
        $dg->enrol_user($this->teacherid, $othercourse->id, $role);

        $feedback = $dg->get_plugin_generator('mod_feedback')->create_instance(['course' => $this->course]);
        $this->cm = get_fast_modinfo($this->course)->get_cm($feedback->cmid);
        \mod_forum\event\course_module_viewed::create(
            [
                'context'  => \context_module::instance($feedback->cmid),
                'courseid' => $this->course->id,
                'objectid' => $feedback->id,
            ]
        )->trigger();

        $ccompletion = new \completion_completion(['course' => $this->course->id, 'userid' => $this->compid]);
        $ccompletion->mark_complete();
        rebuild_course_cache($this->course->id, true);

        $cache = \cache::make('core', 'coursecompletion');
        $cache->set('1_1', 'pseudo');

        $plususer = $this->compid + 1;
        $pluscourse = $this->course->id + 1;
        $cache->set("{$plususer}_{$this->course->id}", 'pseudo');
        $cache->set("{$this->compid}_{$pluscourse}", 'pseudo');
        $cache->set("{$this->compid}{$this->course->id}", 'pseudo');

        // Insert fake course_completion_criteria.
        $DB->insert_record(
            'course_completion_criteria',
            [
                'course' => $this->compid,
                'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
                'module' => 667,
                'moduleinstance' => 668,
            ],
        );
    }

    /**
     * Tests constructing and using coursecompleted condition as part of tree.
     */
    public function test_tree(): void {
        $info1 = new \core_availability\mock_info($this->course, $this->userid);
        $info2 = new \core_availability\mock_info($this->course, $this->compid);

        $structure1 = (object)[
            'op' => '|',
            'show' => true,
            'c' => [(object)['type' => 'coursecompleted', 'id' => true, 'courseid' => 0]],
        ];
        $structure2 = (object)[
            'op' => '|',
            'show' => true,
            'c' => [(object)['type' => 'coursecompleted', 'id' => false, 'courseid' => 0]],
        ];
        $structure3 = (object)[
            'op' => '|',
            'show' => true,
            'c' => [(object)['type' => 'coursecompleted', 'id' => false, 'courseid' => $this->othercourse->id]],
        ];

        $tree1 = new tree($structure1);
        $tree2 = new tree($structure2);
        $tree3 = new tree($structure3);

        $this->setuser($this->compid);
        $this->assertTrue($tree1->check_available(false, $info2, true, $this->compid)->is_available());
        $this->assertFalse($tree2->check_available(false, $info2, true, $this->compid)->is_available());
        $this->assertTrue($tree3->check_available(false, $info2, true, $this->compid)->is_available());

        $this->setuser($this->userid);
        $this->assertFalse($tree1->check_available(false, $info1, true, $this->userid)->is_available());
        $this->assertTrue($tree2->check_available(false, $info1, true, $this->userid)->is_available());
        $this->assertTrue($tree3->check_available(false, $info1, true, $this->userid)->is_available());
    }

    /**
     * Tests the get_description and get_standalone_description functions.
     */
    public function test_get_description(): void {
        $nau = 'Not available unless: ';
        $sections = get_fast_modinfo($this->course)->get_section_info_all();

        $frontend = new frontend();
        $plug = 'availability_coursecompleted';
        $name = 'availability_coursecompleted\frontend';
        $this->assertTrue(\phpunit_util::call_internal_method($frontend, 'allow_add', [$this->course], $name));

        $data = (object) ['id' => $this->course->id, 'criteria_activity' => [$this->cm->id => 1]];
        $criterion = new \completion_criteria_activity();
        $criterion->update_config($data);
        $this->setAdminUser();
        $this->assertTrue(\phpunit_util::call_internal_method($frontend, 'allow_add', [$this->course], $name));
        $this->setUser($this->teacherid);
        $this->assertTrue(\phpunit_util::call_internal_method($frontend, 'allow_add', [$this->course], $name));
        $this->assertTrue(\phpunit_util::call_internal_method($frontend, 'allow_add', [$this->course, null, $sections[0]], $name));
        $this->assertTrue(\phpunit_util::call_internal_method($frontend, 'allow_add', [$this->course, null, $sections[1]], $name));
        $arr = \phpunit_util::call_internal_method($frontend, 'get_javascript_init_params', [$this->course], $name);
        $arr = reset($arr);
        $this->assertCount(2, $arr);
        $this->assertEquals(['id' => 0, 'name' => 'Current course'], $arr[1]);
        $this->assertEquals(['id' => $this->othercourse->id, 'name' => $this->othercourse->shortname], $arr[0]);
        $params = [$this->course, $this->cm, $sections[1]];
        $arr = \phpunit_util::call_internal_method($frontend, 'get_javascript_strings', $params, $name);
        $this->assertEquals(['title', 'select'], $arr);

        $info = new \core_availability\mock_info_module($this->userid, $this->cm);

        $completed = new condition((object)['type' => 'coursecompleted', 'id' => true]);
        $information = $completed->get_description(true, false, $info);
        $this->assertEquals($information, get_string('getdescription', $plug));
        $information = $completed->get_description(true, true, $info);
        $this->assertEquals($information, get_string('getdescriptionnot', $plug));
        $information = $completed->get_standalone_description(true, false, $info);
        $this->assertEquals($information, $nau . get_string('getdescription', $plug));
        $information = $completed->get_standalone_description(true, true, $info);
        $this->assertEquals($information, $nau . get_string('getdescriptionnot', $plug));

        $completed = new condition((object)['type' => 'coursecompleted', 'id' => false]);
        $information = $completed->get_description(true, false, $info);
        $this->assertEquals($information, get_string('getdescriptionnot', $plug));
        $information = $completed->get_description(true, true, $info);
        $this->assertEquals($information, get_string('getdescription', $plug));
        $information = $completed->get_standalone_description(true, false, $info);
        $this->assertEquals($information, $nau . get_string('getdescriptionnot', $plug));
        $information = $completed->get_standalone_description(true, true, $info);
        $this->assertEquals($information, $nau . get_string('getdescription', $plug));

        $name = format_string($this->othercourse->shortname);
        $completed = new condition((object)['type' => 'coursecompleted', 'id' => true, 'courseid' => $this->othercourse->id]);
        $information = $completed->get_description(true, false, $info);
        $this->assertEquals(strip_tags($information), get_string('getotherdescription', $plug, $name));
        $information = $completed->get_description(true, true, $info);
        $this->assertEquals(strip_tags($information, '<b>'), get_string('getotherdescriptionnot', $plug, $name));
        $information = $completed->get_standalone_description(true, false, $info);
        $this->assertEquals(strip_tags($information), $nau . get_string('getotherdescription', $plug, $name));
        $information = $completed->get_standalone_description(true, true, $info);
        $this->assertEquals(strip_tags($information, '<b>'), $nau . get_string('getotherdescriptionnot', $plug, $name));

        set_config('navshowfullcoursenames', true);
        $name = format_string($this->othercourse->fullname);
        $information = $completed->get_description(true, false, $info);
        $this->assertEquals(strip_tags($information), get_string('getotherdescription', $plug, $name));
        $this->assertStringContainsString("/course/view.php?id={$this->othercourse->id}", $information);
    }

    /**
     * Tests the get_description and get_standalone_description functions.
     */
    public function test_get_description_2(): void {
        $info = new \core_availability\mock_info_module($this->userid, $this->cm);
        $completed = new condition((object)['type' => 'coursecompleted', 'id' => true, 'courseid' => 666]);
        $information = $completed->get_description(true, false, $info);
        $this->assertEquals($information, get_string('missing', 'availability_coursecompleted'));
    }

    /**
     * Tests the allow add function.
     */
    public function test_allow_add(): void {
        global $DB, $SITE;
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $dg = $this->getDataGenerator();
        $user = $dg->create_user();
        $this->setUser($user->id);
        $name = 'availability_coursecompleted\frontend';

        $frontend = new frontend();
        $this->assertFalse(\phpunit_util::call_internal_method($frontend, 'allow_add', [$SITE], $name));

        $course = $dg->create_course();
        $user = $dg->create_and_enrol($course, 'teacher');
        $this->setUser($user->id);
        $frontend = new frontend();
        $this->assertFalse(\phpunit_util::call_internal_method($frontend, 'allow_add', [$course], $name));

        $course = $dg->create_course();
        $dg->enrol_user($user->id, $course->id, $role);
        $course = $dg->create_course(['enablecompletion' => 1]);
        $dg->enrol_user($user->id, $course->id, $role);
        $course = $dg->create_course();
        $dg->enrol_user($user->id, $course->id, $role);
        $frontend = new frontend();
        $this->assertFalse(\phpunit_util::call_internal_method($frontend, 'allow_add', [$course], $name));
        $DB->insert_record(
            'course_completion_criteria',
            [
                'course' => $course->id,
                'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
                'module' => 666,
                'moduleinstance' => 666,
            ],
        );
        $DB->insert_record(
            'course_completion_criteria',
            [
                'course' => 666,
                'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
                'module' => 666,
                'moduleinstance' => 666,
            ],
        );
        $this->assertFalse(\phpunit_util::call_internal_method($frontend, 'allow_add', [$course], $name));
        $this->setUser($this->teacherid);
        $this->assertTrue(\phpunit_util::call_internal_method($frontend, 'allow_add', [$this->hiddencourse], $name));
    }

    /**
     * Tests is aplied to user lists.
     */
    public function test_is_applied_to_user_lists(): void {
        $info = new \core_availability\mock_info_module($this->userid, $this->cm);
        $cond = new condition((object)['type' => 'coursecompleted', 'id' => true, 'courseid' => 0]);
        $this->assertTrue($cond->is_applied_to_user_lists());

        $checker = new \core_availability\capability_checker(\context_course::instance($this->course->id));
        $arr = [
            $this->userid => \core_user::get_user($this->userid),
            $this->compid => \core_user::get_user($this->compid),
            $this->teacherid => \core_user::get_user($this->teacherid), ];

        $result = $cond->filter_user_list([], true, $info, $checker);
        $this->assertEquals([], $result);

        $result = $cond->filter_user_list($arr, true, $info, $checker);
        $this->assertArrayHasKey($this->userid, $result);
        $this->assertArrayNotHasKey($this->compid, $result);
        $this->assertArrayHasKey($this->teacherid, $result);

        $result = $cond->filter_user_list($arr, false, $info, $checker);
        $this->assertArrayHasKey($this->teacherid, $result);
        $this->assertArrayHasKey($this->compid, $result);
        $this->assertArrayNotHasKey($this->userid, $result);
    }

    /**
     * Tests no id
     */
    public function test_no_id(): void {
        $info = new info_module($this->cm);
        $cond = new condition((object)['type' => 'coursecompleted']);
        $this->assertTrue($cond->is_available(false, $info, false, $this->userid));
        $this->assertFalse($cond->is_available_for_all());
        $this->assertFalse($cond->update_dependency_id(null, 1, 2));
        $this->assertEquals($cond->__toString(), '{coursecompleted:False}');
        $this->assertEquals(
            $cond->get_standalone_description(true, true, $info),
            'Not available unless: You completed this course.'
        );
    }

    /**
     * Tests a page before and after completion.
     */
    public function test_page(): void {
        $info = new info_module($this->cm);
        $cond = new condition((object)['type' => 'coursecompleted', 'id' => true, 'courseid' => $this->course->id]);
        $this->assertFalse($cond->is_available(false, $info, true, $this->userid));
        $this->assertFalse($cond->is_available(false, $info, false, $this->userid));
        $this->assertTrue($cond->is_available(true, $info, false, $this->userid));
        $this->assertTrue($cond->is_available(true, $info, true, $this->userid));

        $ccompletion = new \completion_completion(['course' => $this->course->id, 'userid' => $this->userid]);
        $ccompletion->mark_complete();
        $this->assertTrue($cond->is_available(false, $info, true, $this->userid));
        $this->assertTrue($cond->is_available(false, $info, false, $this->userid));
        $this->assertFalse($cond->is_available(true, $info, false, $this->userid));
        $this->assertFalse($cond->is_available(true, $info, true, $this->userid));

        // Delete course.
        delete_course($this->course, false, false);
        $this->assertFalse($cond->is_available(false, $info, true, $this->userid));
        $this->assertFalse($cond->is_available(false, $info, false, $this->userid));
        $this->assertFalse($cond->is_available(true, $info, false, $this->userid));
        $this->assertFalse($cond->is_available(true, $info, true, $this->userid));
    }

    /**
     * Tests a restricted module.
     */
    public function test_restricted_module(): void {
        global $DB;
        $sections = get_fast_modinfo($this->course)->get_section_info_all();
        $structure = (object)[
            'op' => '|',
            'show' => true,
            'c' => [(object)['type' => 'coursecompleted', 'id' => true, 'courseid' => $this->othercourse->id]],
        ];
        $tree = new tree($structure);
        $DB->set_field('course_modules', 'availability', json_encode($tree->save()), ['id' => $this->cm->id]);
        $DB->set_field('course_sections', 'availability', json_encode($tree->save()), ['id' => $sections[1]->id]);
        rebuild_course_cache($this->course->id, true);
        $frontend = new frontend();
        $name = 'availability_coursecompleted\frontend';
        $params = [$this->course, $this->cm, $sections[1]];
        $arr = \phpunit_util::call_internal_method($frontend, 'get_javascript_init_params', $params, $name);
        $arr = reset($arr);
        $this->assertCount(4, $arr);
    }
}
