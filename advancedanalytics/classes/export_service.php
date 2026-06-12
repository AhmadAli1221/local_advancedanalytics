<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class export_service {
    
    /**
     * Forces a CSV download to the browser using the provided array data.
     */
    public function export_csv(array $data, string $report_name): void {
        // Clean any accidental whitespace output from other plugins before sending headers
        if (ob_get_length()) {
            ob_end_clean();
        }
        
        // Set standard CSV headers
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $report_name . '_' . date('Ymd_His') . '.csv"');
        
        // Add UTF-8 BOM for strict Excel compatibility
        echo "\xEF\xBB\xBF";
        
        // Write directly to stdout
        $out = fopen('php://output', 'w');
        foreach ($data as $row) { 
            fputcsv($out, $row); 
        }
        fclose($out);
        
        // Halt Moodle execution immediately so UI HTML isn't appended to the CSV
        exit;
    }
}