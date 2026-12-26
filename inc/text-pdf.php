<?php
/**
 * A small PDF writer for plain text documents (inc/ut-investigation-pdfs.php):
 * headings, wrapped paragraphs, label and value rows, a rule, and a header and
 * footer on every page. Letter size, the built-in Helvetica fonts, no images
 * and no library. Text is UTF-8 in and Windows-1252 in the file; a character
 * that set lacks is written as its nearest letter.
 */

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

if (!class_exists('KOP_Text_PDF')) {
    class KOP_Text_PDF {
        const W = 612;
        const H = 792;
        const MARGIN = 54;
        const TOP = 742;      // first line of the body
        const BOTTOM = 66;    // the footer is under this

        private $pages = array();
        private $page = -1;
        private $y = 0;
        private $header;
        private $footer;
        private $info;

        /** Widths of characters 32-255 in thousandths of the font size. */
        private static $widths = null;

        /** $info: Title, Author, Subject. $header and $footer print on every page; the footer adds "Page 1 of 3". */
        public function __construct($header, $footer, array $info = array()) {
            $this->header = self::encode($header);
            $this->footer = self::encode($footer);
            $this->info = $info;
            $this->add_page();
        }

        private static function widths($bold) {
            if (self::$widths === null) {
                self::$widths = array(
                    explode(',', '278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,'
            . '278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,'
            . '667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,'
            . '556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,350,222,556,333,1000,556,556,333,1000,667,333,'
            . '1000,350,611,350,350,222,222,333,333,350,556,1000,333,1000,500,333,944,350,500,667,278,333,556,556,556,556,'
            . '260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,'
            . '667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,'
            . '722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,'
            . '584,611,556,556,556,556,500,556,500'),
                    explode(',', '278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,'
            . '333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,'
            . '667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,'
            . '611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,350,278,556,500,1000,556,556,333,1000,667,333,'
            . '1000,350,611,350,350,278,278,500,500,350,556,1000,333,1000,556,333,944,350,500,667,278,333,556,556,556,556,'
            . '280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,'
            . '722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,'
            . '722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,'
            . '584,611,611,611,611,611,556,611,556'),
                );
            }
            return self::$widths[$bold ? 1 : 0];
        }

        public static function encode($text) {
            $text = (string) $text;
            if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
            $text = preg_replace('/[\x{2010}\x{2011}\x{2212}]/u', '-', $text);
            $text = preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{2028}-\x{202F}\x{2060}\x{FEFF}]/u', '', $text);
            $out = '';
            foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $c) {
                if (strlen($c) === 1) { $out .= $c; continue; }
                $one = @iconv('UTF-8', 'Windows-1252', $c);
                if ($one === false || $one === '') $one = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $c);
                $out .= $one === false || $one === '' ? '?' : $one;
            }
            return $out;
        }

        private static function width($bytes, $size, $bold) {
            $w = self::widths($bold);
            $sum = 0;
            for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
                $o = ord($bytes[$i]);
                if ($o >= 32) $sum += (int) $w[$o - 32];
            }
            return $sum * $size / 1000;
        }

        /** Lines of encoded text no wider than $max; a word longer than a line is broken. */
        private static function wrap($bytes, $size, $bold, $max) {
            $lines = array();
            foreach (preg_split('/\r?\n/', $bytes) as $par) {
                $line = '';
                foreach (preg_split('/[ \t]+/', trim($par)) as $word) {
                    while (self::width($word, $size, $bold) > $max) {
                        $n = strlen($word);
                        while ($n > 1 && self::width(substr($word, 0, $n), $size, $bold) > $max) $n--;
                        if ($line !== '') { $lines[] = $line; $line = ''; }
                        $lines[] = substr($word, 0, $n);
                        $word = substr($word, $n);
                    }
                    $try = $line === '' ? $word : $line . ' ' . $word;
                    if ($line !== '' && self::width($try, $size, $bold) > $max) {
                        $lines[] = $line;
                        $line = $word;
                    } else {
                        $line = $try;
                    }
                }
                $lines[] = $line;
            }
            return $lines;
        }

        private static function escape($bytes) {
            return str_replace(array('\\', '(', ')', "\r"), array('\\\\', '\\(', '\\)', ''), $bytes);
        }

        private function add_page() {
            $this->pages[] = '';
            $this->page++;
            $this->y = self::TOP;
        }

        private function draw($x, $y, $bytes, $size, $bold, $gray) {
            $this->pages[$this->page] .= sprintf("BT /F%d %s Tf %s g %.2F %.2F Td (%s) Tj ET\n", $bold ? 2 : 1, $size, $gray, $x, $y, self::escape($bytes));
        }

        /** Start a new page unless $height points are left on this one. */
        public function keep($height) {
            if ($this->y - $height < self::BOTTOM) $this->add_page();
        }

        public function gap($height) {
            $this->y -= $height;
        }

        /** Options: size, bold, gray (0 black to 1 white), indent. */
        public function text($text, array $o = array()) {
            $size = $o['size'] ?? 10.5;
            $bold = !empty($o['bold']);
            $indent = $o['indent'] ?? 0;
            $lead = $size * 1.36;
            foreach (self::wrap(self::encode($text), $size, $bold, self::W - 2 * self::MARGIN - $indent) as $line) {
                $this->keep($lead);
                $this->y -= $lead;
                if ($line !== '') $this->draw(self::MARGIN + $indent, $this->y, $line, $size, $bold, $o['gray'] ?? 0);
            }
        }

        /** "Label    value", the value wrapped beside the label. */
        public function row($label, $value, $label_width = 120) {
            $size = 10.5;
            $lead = $size * 1.36;
            foreach (self::wrap(self::encode($value), $size, false, self::W - 2 * self::MARGIN - $label_width) as $i => $line) {
                $this->keep($lead);
                $this->y -= $lead;
                if ($i === 0) $this->draw(self::MARGIN, $this->y, self::encode($label), $size, true, 0);
                $this->draw(self::MARGIN + $label_width, $this->y, $line, $size, false, 0);
            }
            $this->y -= 2;
        }

        public function rule() {
            $this->keep(12);
            $this->y -= 8;
            $this->pages[$this->page] .= sprintf("0.7 G 0.75 w %d %.2F m %d %.2F l S\n", self::MARGIN, $this->y, self::W - self::MARGIN, $this->y);
            $this->y -= 2;
        }

        /** The file. The same content always gives the same bytes: no date of making is in it. */
        public function output() {
            $total = count($this->pages);
            $objects = array();
            $objects[1] = '<< /Type /Catalog /Pages 2 0 R /Lang (en-US) /ViewerPreferences << /DisplayDocTitle true >> >>';
            $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
            $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
            $info = '';
            foreach ($this->info as $k => $v) $info .= '/' . preg_replace('/[^A-Za-z]/', '', $k) . ' (' . self::escape("\xFE\xFF" . mb_convert_encoding((string) $v, 'UTF-16BE', 'UTF-8')) . ') ';
            $objects[5] = '<< ' . $info . '/Producer (Kids Over Profits) >>';
            $kids = array();
            $n = 6;
            foreach ($this->pages as $i => $body) {
                $this->page = $i;
                $size = 8.5;
                foreach (self::wrap($this->header, $size, true, self::W - 2 * self::MARGIN) as $j => $line) $this->draw(self::MARGIN, 766 - $j * 11, $line, $size, true, 0.25);
                $foot = self::wrap($this->footer, 8, false, self::W - 2 * self::MARGIN - 70);
                foreach ($foot as $j => $line) $this->draw(self::MARGIN, 44 - $j * 10.5, $line, 8, false, 0.35);
                $num = 'Page ' . ($i + 1) . ' of ' . $total;
                $this->draw(self::W - self::MARGIN - self::width($num, 8, false), 44, $num, 8, false, 0.35);
                $stream = $this->pages[$i];
                $this->pages[$i] = $body;
                $objects[$n] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents " . ($n + 1) . ' 0 R >>';
                $packed = function_exists('gzcompress') ? gzcompress($stream, 9) : false;
                $objects[$n + 1] = $packed !== false
                    ? '<< /Length ' . strlen($packed) . " /Filter /FlateDecode >>\nstream\n" . $packed . "\nendstream"
                    : '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
                $kids[] = $n . ' 0 R';
                $n += 2;
            }
            $objects[2] = '<< /Type /Pages /Count ' . $total . ' /Kids [' . implode(' ', $kids) . '] >>';
            ksort($objects);
            $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
            $at = array();
            foreach ($objects as $id => $o) {
                $at[$id] = strlen($pdf);
                $pdf .= $id . " 0 obj\n" . $o . "\nendobj\n";
            }
            $xref = strlen($pdf);
            $pdf .= "xref\n0 " . $n . "\n0000000000 65535 f \n";
            for ($i = 1; $i < $n; $i++) $pdf .= sprintf("%010d 00000 n \n", $at[$i]);
            return $pdf . "trailer\n<< /Size " . $n . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        }
    }
}
