<?php
/**
 * News story identity: title-based duplicate detection and cross-outlet
 * story grouping.
 *
 * Two related problems share the normalization in this file:
 *
 * 1. DUPLICATE: the same article resubmitted — same outlet, same title, but a
 *    different URL (AMP/print/syndication-path variants of one page), which the
 *    URL guard in url-dedupe.php cannot catch. These are blocked with a 409.
 *
 * 2. SAME STORY, DIFFERENT OUTLETS: several outlets covering one event. These
 *    are welcome — they are clustered under a shared story_group_id so the feed
 *    can render one card with an "Also covered by" list instead of N near-
 *    identical cards. The group id is the id of the group's lowest-id article;
 *    every member (anchor included) carries it. NULL means standalone.
 *
 * The line between the two: identical normalized title on the SAME outlet is a
 * duplicate; a matching story on a DIFFERENT outlet is coverage.
 */

require_once __DIR__ . '/news-mentions.php';

if (!function_exists('kop_news_normalize_title')) {

    /** Lowercased, punctuation-free, whitespace-collapsed title key. */
    function kop_news_normalize_title(?string $title): string {
        $t = strtolower(trim((string) $title));
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /** Outlet key: lowercased, punctuation-free, leading "the " dropped. */
    function kop_news_outlet_key(?string $outlet): string {
        $o = kop_news_normalize_title($outlet);
        return preg_replace('/^the\s+/', '', $o);
    }

    /**
     * Significant title tokens for similarity scoring: stopwords and words
     * shorter than 3 chars dropped, deduplicated, returned flipped
     * (token => true) for O(1) intersection.
     */
    function kop_news_title_tokens(?string $title): array {
        static $stop = null;
        if ($stop === null) {
            $stop = array_flip([
                'the', 'and', 'for', 'that', 'this', 'with', 'from', 'after',
                'over', 'into', 'about', 'amid', 'against', 'her', 'his', 'its',
                'their', 'was', 'are', 'were', 'has', 'have', 'had', 'been',
                'will', 'would', 'could', 'says', 'say', 'said', 'new', 'more',
                'who', 'what', 'when', 'where', 'why', 'how', 'not', 'now',
                'you', 'your', 'they', 'them', 'she', 'him', 'out', 'off',
                'former', 'report', 'reports', 'news',
            ]);
        }
        $out = [];
        foreach (explode(' ', kop_news_normalize_title($title)) as $w) {
            if (strlen($w) >= 3 && !isset($stop[$w])) {
                $out[$w] = true;
            }
        }
        return $out;
    }

    /**
     * Overlap coefficient between two flipped token sets:
     * |A ∩ B| / min(|A|, |B|). 0.0 when either side is empty.
     */
    function kop_news_token_overlap(array $a, array $b): float {
        if (empty($a) || empty($b)) {
            return 0.0;
        }
        $shared = count(array_intersect_key($a, $b));
        return $shared / min(count($a), count($b));
    }

    /**
     * Words most articles here share (flipped). Sharing only these says two articles
     * are about the same kind of thing, not the same story.
     */
    function kop_news_common_tokens(): array {
        static $common = null;
        if ($common === null) {
            $common = array_flip([
                'teen', 'teens', 'teenager', 'teenagers', 'youth', 'youths', 'juvenile', 'juveniles', 'child', 'children',
                'kids', 'minor', 'minors', 'boy', 'boys', 'girl', 'girls', 'student', 'students', 'resident', 'residents',
                'survivor', 'survivors', 'victim', 'victims', 'family', 'families', 'parents', 'mother', 'mom', 'man', 'woman',
                'year', 'years', 'old', 'olds', 'troubled', 'industry',
                'detention', 'center', 'centers', 'centre', 'facility', 'facilities', 'school', 'schools', 'academy', 'boarding',
                'treatment', 'residential', 'program', 'programs', 'home', 'homes', 'group', 'ranch', 'camp', 'prison', 'jail',
                'behavioral', 'health', 'mental', 'wilderness', 'therapy', 'therapeutic', 'reform', 'christian', 'challenge',
                'staff', 'staffer', 'staffers', 'employee', 'employees', 'worker', 'workers', 'counselor', 'teacher', 'officer',
                'guard', 'owner', 'director', 'state', 'county', 'police', 'officials', 'court', 'judge', 'federal',
                'abuse', 'abused', 'abusing', 'abusive', 'sexual', 'sexually', 'sex', 'assault', 'assaulted', 'assaulting',
                'alleged', 'allegedly', 'alleges', 'allege', 'alleging', 'allegations', 'claims', 'claim', 'accused', 'accuses',
                'arrested', 'arrest', 'charged', 'charges', 'charge', 'case', 'cases', 'crime', 'crimes', 'trial', 'sentenced',
                'lawsuit', 'lawsuits', 'suit', 'sue', 'sues', 'sued', 'filed', 'files', 'settlement', 'death', 'dies', 'died', 'dead',
                'investigation', 'investigated', 'investigating', 'close', 'closes', 'closed', 'closing', 'closure', 'shut',
            ]);
        }
        return $common;
    }

    /** Shared title words that are not common ones (kop_news_common_tokens()). */
    function kop_news_shared_telling(array $a, array $b): int {
        return count(array_diff_key(array_intersect_key($a, $b), kop_news_common_tokens()));
    }

    /** Normalized facility-name keys from a facilities_mentioned value. */
    function kop_news_facility_keys($facilitiesMentioned): array {
        $out = [];
        foreach (kop_facility_mention_names($facilitiesMentioned) as $name) {
            $k = kop_news_normalize_title($name);
            if ($k !== '') {
                $out[$k] = true;
            }
        }
        return $out;
    }

    /**
     * Precompute the comparison profile for one news row. $row needs
     * article_title, alternate_title, publication_name, publication_date,
     * facilities_mentioned.
     */
    function kop_news_story_profile(array $row): array {
        $tokenSets = [];
        foreach ([$row['article_title'] ?? '', $row['alternate_title'] ?? ''] as $t) {
            $tokens = kop_news_title_tokens($t);
            if (!empty($tokens)) {
                $tokenSets[] = $tokens;
            }
        }
        $date = null;
        if (!empty($row['publication_date'])) {
            $ts = strtotime($row['publication_date']);
            $date = $ts !== false ? $ts : null;
        }
        return [
            'tokenSets'  => $tokenSets,
            'date'       => $date,
            'facilities' => kop_news_facility_keys($row['facilities_mentioned'] ?? '[]'),
            'titles'     => array_flip(array_filter([
                kop_news_normalize_title($row['article_title'] ?? ''),
                kop_news_normalize_title($row['alternate_title'] ?? ''),
            ])),
        ];
    }

    /**
     * Are two profiles the same story (as told by different articles)?
     *
     * Publication dates within 14 days, then one of:
     *   - the same title (4+ significant words);
     *   - strong title agreement: >= 60% of the shorter title's significant words
     *     shared, at least two of them telling (not in kop_news_common_tokens());
     *   - a shared facility, >= 30% agreement once the facility's own name is
     *     left out, and two shared words left, one of them telling.
     * An article with no date matches only on the same title: with nothing to
     * place it in time, it used to tie together stories years apart.
     * Alternate titles take part: any (title|alt) x (title|alt) pair may match.
     */
    function kop_news_same_story(array $pa, array $pb): bool {
        $dated = $pa['date'] !== null && $pb['date'] !== null;
        if ($dated && abs($pa['date'] - $pb['date']) > 14 * 86400) {
            return false;
        }
        foreach (array_keys(array_intersect_key($pa['titles'], $pb['titles'])) as $title) {
            if (count(kop_news_title_tokens((string) $title)) >= 4) {
                return true;
            }
        }
        if (!$dated) {
            return false;
        }

        foreach ($pa['tokenSets'] as $ta) {
            foreach ($pb['tokenSets'] as $tb) {
                if (min(count($ta), count($tb)) >= 3 && kop_news_token_overlap($ta, $tb) >= 0.6
                    && kop_news_shared_telling($ta, $tb) >= 2) {
                    return true;
                }
            }
        }

        $sharedFacilities = array_intersect_key($pa['facilities'], $pb['facilities']);
        if (empty($sharedFacilities)) {
            return false;
        }

        // Facility branch: the facility's own name appearing in both titles is
        // not evidence of the same story (an arrest and a lawsuit at one
        // facility share those words). Score only the remaining tokens.
        $facilityTokens = [];
        foreach (array_keys($sharedFacilities) as $name) {
            $facilityTokens += kop_news_title_tokens((string) $name);
        }
        foreach ($pa['tokenSets'] as $ta) {
            $ta = array_diff_key($ta, $facilityTokens);
            foreach ($pb['tokenSets'] as $tb) {
                $tb = array_diff_key($tb, $facilityTokens);
                if (kop_news_token_overlap($ta, $tb) >= 0.3 && count(array_intersect_key($ta, $tb)) >= 2
                    && kop_news_shared_telling($ta, $tb) >= 1) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * How many of a group's articles a newcomer (or another group) must match to
     * join it: half. One look-alike pair no longer merges two whole stories.
     */
    function kop_news_story_joins(int $matches, int $pairs): bool {
        return $pairs > 0 && $matches * 2 >= $pairs;
    }

    /**
     * Existing rows that are the SAME ARTICLE as the submission: identical
     * normalized title (against stored article_title or alternate_title) on
     * the same outlet. Rejected/deleted rows don't count, so resubmitting
     * something previously rejected stays possible. Returns the same
     * ['id','status','title','url'] shape as kop_find_url_duplicates so
     * kop_block_if_duplicate can consume it.
     */
    function kop_news_find_title_duplicates(
        PDO $pdo,
        ?string $title,
        ?string $outlet,
        int $excludeId = 0
    ): array {
        $titleKey = kop_news_normalize_title($title);
        if ($titleKey === '') {
            return [];
        }
        $outletKey = kop_news_outlet_key($outlet);

        // Coarse prefilter on outlet or exact raw title; precise confirmation
        // (punctuation-insensitive) happens in PHP below.
        $sql = "SELECT id, article_title, alternate_title, publication_name, article_url, status
                FROM news_submissions
                WHERE status <> 'deleted'
                  AND (LOWER(TRIM(publication_name)) = ? OR LOWER(article_title) = ? OR LOWER(alternate_title) = ?)
                LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $rawTitle = strtolower(trim((string) $title));
        $stmt->execute([strtolower(trim((string) $outlet)), $rawTitle, $rawTitle]);

        $matches = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($excludeId > 0 && (int) $row['id'] === $excludeId) {
                continue;
            }
            if (kop_news_outlet_key($row['publication_name']) !== $outletKey) {
                continue;
            }
            $titleMatch = kop_news_normalize_title($row['article_title']) === $titleKey
                || kop_news_normalize_title($row['alternate_title']) === $titleKey;
            if ($titleMatch) {
                $matches[] = [
                    'id'     => (int) $row['id'],
                    'status' => $row['status'],
                    'title'  => $row['article_title'],
                    'url'    => $row['article_url'],
                ];
            }
        }
        return $matches;
    }

    /**
     * news_submissions.story_group_manual exists (MySQL on the site, SQLite in
     * the offline tests). 1 = an admin set this row's story group by hand
     * (inc/story-coverage.php): the automatic grouping below never changes it
     * and never joins another article to it.
     */
    function kop_news_story_manual_ensure(PDO $pdo): bool {
        static $done = [];
        $key = spl_object_hash($pdo);
        if (isset($done[$key])) {
            return $done[$key];
        }
        try {
            $pdo->query('SELECT story_group_manual FROM news_submissions WHERE 1 = 0');
            return $done[$key] = true;
        } catch (Throwable $e) {
            // missing: add it below
        }
        try {
            $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
            $pdo->exec($sqlite
                ? 'ALTER TABLE news_submissions ADD COLUMN story_group_manual INTEGER NOT NULL DEFAULT 0'
                : "ALTER TABLE news_submissions ADD COLUMN story_group_manual tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = story_group_id set by hand; the automatic grouping leaves the row alone' AFTER story_group_id");
            return $done[$key] = true;
        } catch (Throwable $e) {
            error_log('kop news story groups: could not add story_group_manual: ' . $e->getMessage());
            return $done[$key] = false;
        }
    }

    /** " AND <col> = 0" when the manual flag exists, so automatic queries skip hand-set rows. */
    function kop_news_story_auto_sql(PDO $pdo, string $col = 'story_group_manual'): string {
        return kop_news_story_manual_ensure($pdo) ? " AND COALESCE($col, 0) = 0" : '';
    }

    /**
     * Match a just-saved row against existing coverage and assign/merge its
     * story group. Returns the group id, or null when the row stays standalone.
     * Tolerates a database that predates the story_group_id migration (no-op).
     * A row grouped by hand keeps its group.
     */
    function kop_news_assign_story_group(PDO $pdo, int $id): ?int {
        try {
            $auto = kop_news_story_auto_sql($pdo);
            $stmt = $pdo->prepare(
                "SELECT id, article_title, alternate_title, publication_name,
                        publication_date, facilities_mentioned, story_group_id
                 FROM news_submissions WHERE id = ?$auto"
            );
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                if ($auto !== '') {
                    $g = $pdo->prepare("SELECT story_group_id FROM news_submissions WHERE id = ?");
                    $g->execute([$id]);
                    $gid = $g->fetchColumn();
                    return $gid ? (int) $gid : null;
                }
                return null;
            }
            $profile = kop_news_story_profile($row);

            // Candidates: live rows near this one's publication date, plus every
            // member of their groups (a group is joined on half its articles).
            $cols = "id, article_title, alternate_title, publication_name,
                           publication_date, facilities_mentioned, story_group_id";
            $live = "id != ? AND status NOT IN ('rejected', 'deleted')$auto";
            $sql = "SELECT $cols FROM news_submissions WHERE $live";
            $params = [$id];
            if ($profile['date'] !== null) {
                $sql .= " AND (publication_date IS NULL OR publication_date BETWEEN ? AND ?)";
                $params[] = date('Y-m-d', $profile['date'] - 14 * 86400);
                $params[] = date('Y-m-d', $profile['date'] + 14 * 86400);
            }
            $sql .= " ORDER BY id DESC LIMIT 1500";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $matchedGids = [];      // group id => true, for groups holding a match
            $loose = [];            // matched rows with no group yet
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $cand) {
                if (!kop_news_same_story($profile, kop_news_story_profile($cand))) {
                    continue;
                }
                if (!empty($cand['story_group_id'])) {
                    $matchedGids[(int) $cand['story_group_id']] = true;
                } else {
                    $loose[] = (int) $cand['id'];
                }
            }

            // The group it matches best, if it matches at least half of it.
            $gid = null;
            $best = 0;
            $members = $pdo->prepare("SELECT $cols FROM news_submissions WHERE $live AND story_group_id = ?");
            foreach (array_keys($matchedGids) as $g) {
                $members->execute([$id, $g]);
                $rows = $members->fetchAll(PDO::FETCH_ASSOC);
                $hits = 0;
                foreach ($rows as $m) {
                    if (kop_news_same_story($profile, kop_news_story_profile($m))) $hits++;
                }
                if ($hits > $best && kop_news_story_joins($hits, count($rows))) {
                    $best = $hits;
                    $gid = $g;
                }
            }

            $set = $pdo->prepare("UPDATE news_submissions SET story_group_id = ? WHERE id = ?");
            if ($gid === null && $loose) {
                // A new story: this article and the one nearest it by id.
                rsort($loose);
                $gid = min($id, $loose[0]);
                $set->execute([$gid, $loose[0]]);
            }
            if ($gid === null) {
                // No coverage found. Clear a stale group from a prior edit.
                if (!empty($row['story_group_id'])) {
                    $set->execute([null, $id]);
                }
                return null;
            }
            $set->execute([$gid, $id]);
            return $gid;
        } catch (PDOException $e) {
            // Grouping is an enhancement; never let it fail a save (e.g. the
            // story_group_id column not migrated yet).
            error_log('kop_news_assign_story_group: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Re-cluster every live news row from scratch. Returns
     * ['articles' => n, 'groups' => n, 'grouped_articles' => n].
     */
    function kop_news_rebuild_story_groups(PDO $pdo): array {
        // Rows grouped by hand (story_group_manual) keep their groups and join no other.
        $auto = kop_news_story_auto_sql($pdo);
        $rows = $pdo->query(
            "SELECT id, article_title, alternate_title, publication_name,
                    publication_date, facilities_mentioned
             FROM news_submissions
             WHERE status NOT IN ('rejected', 'deleted')$auto
             ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $profiles = [];
        foreach ($rows as $row) {
            $profiles[(int) $row['id']] = kop_news_story_profile($row);
        }

        // Pairwise matches, in date order so the loop can stop at the 14-day window.
        $ids = array_keys($profiles);
        usort($ids, static function ($a, $b) use ($profiles) {
            $da = $profiles[$a]['date'];
            $db = $profiles[$b]['date'];
            if ($da === $db) { return $a <=> $b; }
            if ($da === null) { return 1; }
            if ($db === null) { return -1; }
            return $da <=> $db;
        });
        $undated = array_values(array_filter($ids, static function ($id) use ($profiles) { return $profiles[$id]['date'] === null; }));
        $links = [];    // id => [id => true]
        $pairs = [];    // [title agreement, a, b]
        $n = count($ids);
        for ($i = 0; $i < $n; $i++) {
            $pi = $profiles[$ids[$i]];
            $later = [];
            for ($j = $i + 1; $j < $n; $j++) {
                $dj = $profiles[$ids[$j]]['date'];
                if ($pi['date'] !== null && ($dj === null || $dj - $pi['date'] > 14 * 86400)) {
                    break;
                }
                $later[] = $ids[$j];
            }
            if ($pi['date'] !== null) {
                $later = array_merge($later, $undated);
            }
            foreach ($later as $other) {
                if (!kop_news_same_story($pi, $profiles[$other])) {
                    continue;
                }
                $links[$ids[$i]][$other] = $links[$other][$ids[$i]] = true;
                $score = 0.0;
                foreach ($pi['tokenSets'] as $ta) {
                    foreach ($profiles[$other]['tokenSets'] as $tb) {
                        $score = max($score, kop_news_token_overlap($ta, $tb));
                    }
                }
                $pairs[] = [$score, $ids[$i], $other];
            }
        }

        // Closest pairs first; two groups merge only when at least half of the
        // pairs across them match, so a chain of look-alikes can't run on.
        usort($pairs, static function ($x, $y) {
            return [$y[0], $x[1], $x[2]] <=> [$x[0], $y[1], $y[2]];
        });
        $clusterOf = [];
        $clusters = [];
        foreach ($ids as $id) {
            $clusterOf[$id] = $id;
            $clusters[$id] = [$id];
        }
        foreach ($pairs as [, $a, $b]) {
            $ca = $clusterOf[$a];
            $cb = $clusterOf[$b];
            if ($ca === $cb) {
                continue;
            }
            $hits = 0;
            foreach ($clusters[$ca] as $x) {
                foreach ($clusters[$cb] as $y) {
                    if (isset($links[$x][$y])) $hits++;
                }
            }
            if (!kop_news_story_joins($hits, count($clusters[$ca]) * count($clusters[$cb]))) {
                continue;
            }
            foreach ($clusters[$cb] as $y) {
                $clusterOf[$y] = $ca;
            }
            $clusters[$ca] = array_merge($clusters[$ca], $clusters[$cb]);
            unset($clusters[$cb]);
        }

        // Members per group, keyed by the lowest id in it.
        $components = [];
        foreach ($clusters as $members) {
            $components[min($members)] = $members;
        }

        $pdo->exec("UPDATE news_submissions SET story_group_id = NULL WHERE 1 = 1$auto");
        $set = $pdo->prepare("UPDATE news_submissions SET story_group_id = ? WHERE id = ?");
        $groups = 0;
        $groupedArticles = 0;
        foreach ($components as $root => $members) {
            if (count($members) < 2) {
                continue;
            }
            $groups++;
            foreach ($members as $memberId) {
                $set->execute([$root, $memberId]);
                $groupedArticles++;
            }
        }

        return [
            'articles'         => count($rows),
            'groups'           => $groups,
            'grouped_articles' => $groupedArticles,
        ];
    }
}
