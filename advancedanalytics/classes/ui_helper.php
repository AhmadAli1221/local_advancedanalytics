<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class ui_helper {
    /**
     * Generates the role-aware tab navigation for the plugin.
     */
    public static function render_tabs(string $active_tab): string {
        $context = \context_system::instance();
        
        $is_admin   = has_capability('local/advancedanalytics:viewall', $context) || is_siteadmin();
        $is_manager = has_capability('local/advancedanalytics:viewdepartment', $context);
        
        $tabs = [];
        
        if ($is_admin) {
            $tabs = [
                'executive'  => ['text' => get_string('page_executive', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/executive.php'],
                'department' => ['text' => get_string('page_department', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/department.php'],
                'compliance' => ['text' => get_string('page_compliance', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/compliance.php'],
                'quiz'       => ['text' => get_string('page_quiz', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/quiz.php'],
                'timespent'  => ['text' => get_string('page_timespent', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/timespent.php'],
                'debug'      => ['text' => get_string('page_debug', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/debug.php']
            ];
        } elseif ($is_manager) {
            $tabs = [
                'department' => ['text' => get_string('page_department', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/department.php'],
                'compliance' => ['text' => get_string('page_compliance', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/compliance.php'],
                'quiz'       => ['text' => get_string('page_quiz', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/quiz.php'],
                'timespent'  => ['text' => get_string('page_timespent', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/timespent.php']
            ];
        } else {
            $tabs = [
                'learner'    => ['text' => get_string('page_learner', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/learner.php'],
                'compliance' => ['text' => get_string('page_compliance', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/compliance.php'],
                'timespent'  => ['text' => get_string('page_timespent', 'local_advancedanalytics'), 'url' => '/local/advancedanalytics/pages/timespent.php']
            ];
        }

        $html = \html_writer::start_tag('ul', ['class' => 'nav nav-tabs mb-4']);
        foreach ($tabs as $id => $tab) {
            $active = ($id === $active_tab) ? 'active font-weight-bold' : '';
            $url = new \moodle_url($tab['url']);
            $html .= \html_writer::start_tag('li', ['class' => 'nav-item']);
            $html .= \html_writer::link($url, $tab['text'], ['class' => "nav-link $active"]);
            $html .= \html_writer::end_tag('li');
        }
        $html .= \html_writer::end_tag('ul');
        
        return $html;
    }
}