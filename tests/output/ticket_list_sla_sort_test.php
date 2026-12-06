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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Tests for "Sort by SLA urgency" on the ticket list.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\output;

use local_moodesk\domain\department;
use local_moodesk\domain\ticket;
use local_moodesk\service\ticket_service;

/**
 * The SLA sort orders the whole view, not each page.
 *
 * Up to 3.0.7 the list sorted the rows of the current page only, so a ticket
 * in breach on page 3 of the view never reached page 1. The order is now:
 * breach, warning, the other active tickets, then resolved and closed; within
 * each group newest first, id as tiebreaker.
 *
 * Fixtures: the response target is 10 hours and the resolution target is off.
 * A ticket raised 1 hour ago is ok, 9 hours ago in warning, 11 hours ago in
 * breach.
 *
 * @covers \local_moodesk\output\ticket_list_results
 * @covers \local_moodesk\service\sla_service
 */
final class ticket_list_sla_sort_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $requester;

    /** @var \stdClass Agent holding :viewall, the acting user. */
    private \stdClass $agent;

    /** @var int The agent's department. */
    private int $departmentid;

    /** @var int The instant the fixtures are placed around. */
    private int $now;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        set_config('sla_response_hours_normal', 10, 'local_moodesk');
        set_config('sla_resolve_hours_normal', 0, 'local_moodesk');

        $this->requester = $this->getDataGenerator()->create_user();
        $this->agent = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'mhd_agent'], MUST_EXIST);
        role_assign($roleid, $this->agent->id, \context_system::instance()->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($this->agent);

        $this->departmentid = (int) $DB->insert_record('local_moodesk_department', (object) [
            'name' => 'Support',
            'isactive' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $this->agent->id,
        ]);
        $DB->insert_record('local_moodesk_dept_member', (object) [
            'departmentid' => $this->departmentid,
            'userid' => $this->agent->id,
            'timecreated' => time(),
        ]);

        $this->now = time();
    }

    protected function tearDown(): void {
        ticket_list_results::set_warning_chunk_for_testing(null);
        parent::tearDown();
    }

    /**
     * Raise one ticket directly, without events or automations.
     *
     * @param int $timecreated
     * @param array $fields Overrides: status, assigneeid, sla_breached.
     * @return int Ticket id.
     */
    private function ticket(int $timecreated, array $fields = []): int {
        global $DB;

        return (int) $DB->insert_record('local_moodesk_ticket', (object) ($fields + [
            'userid' => $this->requester->id,
            'createdby' => $this->requester->id,
            'subject' => 'Ticket',
            'status' => ticket::STATUS_OPEN,
            'priority' => ticket::PRIORITY_NORMAL,
            'source' => ticket::SOURCE_WEB,
            'departmentid' => $this->departmentid,
            'assigneeid' => null,
            'timecreated' => $timecreated,
            'timemodified' => $timecreated,
            'usermodified' => $this->requester->id,
        ]));
    }

    /**
     * The ids of one page of the list, the total, and the rows.
     *
     * @param string $querystring Without page.
     * @param int $page
     * @return array{ids: int[], total: int, rows: array}
     */
    private function page(string $querystring, int $page): array {
        $query = ticket_list_query::from_query_string($querystring . '&page=' . $page, true);
        $context = ticket_list_results::create($query, (int) $this->agent->id, true)->get_context();

        return [
            'ids' => array_map(static fn(array $row): int => (int) $row['id'], $context['tickets']),
            'total' => (int) $context['total'],
            'rows' => $context['tickets'],
        ];
    }

    /**
     * Every page until one comes back empty, concatenated.
     *
     * @param string $querystring Without page.
     * @return array{ids: int[], totals: int[], sizes: int[]}
     */
    private function all_pages(string $querystring): array {
        $ids = [];
        $totals = [];
        $sizes = [];
        for ($page = 0; $page < 20; $page++) {
            $result = $this->page($querystring, $page);
            $totals[] = $result['total'];
            $sizes[] = count($result['ids']);
            if (!$result['ids']) {
                break;
            }
            $ids = array_merge($ids, $result['ids']);
        }

        return ['ids' => $ids, 'totals' => $totals, 'sizes' => $sizes];
    }

    /**
     * Sort [id => timecreated] the way the list orders a group: newest first, then id.
     *
     * @param int[] $group Creation time keyed by ticket id.
     * @return int[]
     */
    private static function list_order(array $group): array {
        uksort($group, static fn(int $a, int $b): int => [$group[$b], $b] <=> [$group[$a], $a]);
        return array_keys($group);
    }

    /**
     * A view where, in the default order, every breached ticket is past page 2:
     * 10 closed tickets on top, 40 ok, 35 in warning, 35 in breach, 10 more
     * closed at the bottom. 130 tickets, five pages.
     *
     * @param array $fields Applied to every ticket.
     * @return int[] Ids in the expected SLA order.
     */
    private function mixed_view(array $fields = []): array {
        $groups = ['breach' => [], 'warning' => [], 'ok' => [], 'terminal' => []];
        for ($i = 0; $i < 10; $i++) {
            $t = $this->now - 60 - $i;
            $groups['terminal'][$this->ticket($t, ['status' => ticket::STATUS_CLOSED] + $fields)] = $t;
        }
        for ($i = 0; $i < 40; $i++) {
            $t = $this->now - HOURSECS - $i;
            $groups['ok'][$this->ticket($t, $fields)] = $t;
        }
        for ($i = 0; $i < 35; $i++) {
            $t = $this->now - 9 * HOURSECS - $i;
            $groups['warning'][$this->ticket($t, $fields)] = $t;
            $t = $this->now - 11 * HOURSECS - $i;
            $groups['breach'][$this->ticket($t, $fields)] = $t;
        }
        for ($i = 0; $i < 10; $i++) {
            $t = $this->now - 20 * HOURSECS - $i;
            $groups['terminal'][$this->ticket($t, ['status' => ticket::STATUS_RESOLVED] + $fields)] = $t;
        }

        return array_merge(...array_map([self::class, 'list_order'], array_values($groups)));
    }

    /**
     * Each view, with its fixture, and the block size of the walk.
     *
     * @return array<string, array{string, array, int|null}>
     */
    public static function view_provider(): array {
        $cases = [];
        foreach ([[null, 'one block'], [7, 'blocks of 7']] as [$chunk, $label]) {
            $cases["all, $label"] = [department::VIEW_ALL, [], $chunk];
            $cases["mine, $label"] = [department::VIEW_MINE, ['assigneeid' => 'agent'], $chunk];
            $cases["unassigned, $label"] = [department::VIEW_UNASSIGNED, [], $chunk];
            $cases["department, $label"] = [department::VIEW_DEPARTMENT, ['assigneeid' => 'agent'], $chunk];
        }

        return $cases;
    }

    /**
     * The whole view comes out in SLA order, page after page, in each view;
     * the total is the unsorted list's.
     *
     * @dataProvider view_provider
     * @param string $view
     * @param array $fields
     * @param int|null $chunk
     */
    public function test_the_whole_view_is_sorted(string $view, array $fields, ?int $chunk): void {
        ticket_list_results::set_warning_chunk_for_testing($chunk);
        if (($fields['assigneeid'] ?? null) === 'agent') {
            $fields['assigneeid'] = (int) $this->agent->id;
        }
        $expected = $this->mixed_view($fields);

        $sorted = $this->all_pages('view=' . $view . '&sort=sla');
        $unsorted = $this->all_pages('view=' . $view);

        $this->assertSame($expected, $sorted['ids']);
        $this->assertSame([30, 30, 30, 30, 10, 0], $sorted['sizes']);
        $this->assertSame(array_fill(0, 6, 130), $sorted['totals']);
        $this->assertSame($unsorted['totals'], $sorted['totals']);
        $this->assertEqualsCanonicalizing($unsorted['ids'], $sorted['ids']);

        // A breached ticket that the default order puts on page 4 now opens page 1.
        $first = $this->page('view=' . $view . '&sort=sla', 0)['rows'][0];
        $this->assertTrue($first['sla_breach']);
    }

    /**
     * The page's rows carry the badge their position promises.
     */
    public function test_the_order_agrees_with_the_badges(): void {
        $this->mixed_view();

        $scores = [];
        for ($page = 0; $page < 5; $page++) {
            foreach ($this->page('view=all&sort=sla', $page)['rows'] as $row) {
                $scores[] = $row['sla_urgency_score'];
            }
        }

        $this->assertSame(array_merge(array_fill(0, 35, 3), array_fill(0, 35, 2), array_fill(0, 60, 0)), $scores);
    }

    /**
     * With every ticket of a group raised in the same second, the id tiebreaker
     * keeps each row on exactly one page and one block of the walk, and pages
     * that straddle two groups are exact.
     */
    public function test_tickets_of_the_same_second_are_neither_repeated_nor_lost(): void {
        ticket_list_results::set_warning_chunk_for_testing(7);
        $groups = ['breach' => [], 'warning' => [], 'ok' => [], 'terminal' => []];
        for ($i = 0; $i < 23; $i++) {
            $groups['ok'][] = $this->ticket($this->now - HOURSECS);
            $groups['terminal'][] = $this->ticket($this->now - HOURSECS, ['status' => ticket::STATUS_CLOSED]);
            $groups['warning'][] = $this->ticket($this->now - 9 * HOURSECS);
            $groups['breach'][] = $this->ticket($this->now - 11 * HOURSECS);
        }
        $expected = [];
        foreach ($groups as $ids) {
            rsort($ids);
            $expected = array_merge($expected, $ids);
        }

        $result = $this->all_pages('view=all&sort=sla');

        $this->assertSame($expected, $result['ids']);
        $this->assertSame([30, 30, 30, 2, 0], $result['sizes']);
        $this->assertSame(array_fill(0, 5, 92), $result['totals']);
    }

    /**
     * The order follows the live verdict, not the hourly sla_breached flag:
     * an overdue ticket the task has not flagged yet comes first, a ticket
     * with a stale flag does not, and a closed ticket that breached in the
     * past stays among the closed ones.
     */
    public function test_the_order_is_live_not_the_stored_flag(): void {
        $stale = $this->ticket($this->now - 60, ['sla_breached' => 1]);
        $history = $this->ticket($this->now - 30, ['status' => ticket::STATUS_CLOSED, 'sla_breached' => 1]);
        $overdue = $this->ticket($this->now - 11 * HOURSECS, ['sla_breached' => 0]);

        $this->assertSame([$overdue, $stale, $history], $this->page('view=all&sort=sla', 0)['ids']);
    }

    /**
     * The user's status filter decides which parts run: only terminal statuses
     * reads exactly what the unsorted list reads (no walk), only active ones
     * lists no terminal ticket, and a mix keeps the terminal ones last.
     */
    public function test_a_status_filter_combines_with_the_sort(): void {
        global $DB;
        ticket_list_results::set_warning_chunk_for_testing(7);
        $expected = $this->mixed_view();
        $active = array_slice($expected, 0, 110);
        $terminal = array_slice($expected, 110);

        $closed = 'view=all&status[]=' . ticket::STATUS_CLOSED . '&status[]=' . ticket::STATUS_RESOLVED;
        $this->assertSame($terminal, $this->all_pages($closed . '&sort=sla')['ids']);

        // Warm up, then compare the reads of one page with and without the sort.
        $this->page($closed . '&sort=sla', 0);
        $before = $DB->perf_get_reads();
        $this->page($closed, 0);
        $plain = $DB->perf_get_reads() - $before;
        $before = $DB->perf_get_reads();
        $this->page($closed . '&sort=sla', 0);
        $this->assertSame($plain, $DB->perf_get_reads() - $before);

        $open = $this->all_pages('view=all&status[]=' . ticket::STATUS_OPEN . '&sort=sla');
        $this->assertSame($active, $open['ids']);
        $this->assertSame(110, $open['totals'][0]);

        $mixed = $this->all_pages('view=all&status[]=' . ticket::STATUS_OPEN . '&status[]=' . ticket::STATUS_CLOSED . '&sort=sla');
        $closedonly = array_slice($terminal, 0, 10);
        $this->assertSame(array_merge($active, $closedonly), $mixed['ids']);
        $this->assertSame(120, $mixed['totals'][0]);
    }

    /**
     * The sort combines with the other SLA filters: with "breached only" it
     * orders the flagged tickets, with "warning only" every row is a warning.
     */
    public function test_the_sort_combines_with_the_sla_filters(): void {
        $breach = $this->ticket($this->now - 11 * HOURSECS, ['sla_breached' => 1]);
        $stale = $this->ticket($this->now - 60, ['sla_breached' => 1]);
        $closed = $this->ticket($this->now - 30, ['status' => ticket::STATUS_CLOSED, 'sla_breached' => 1]);
        $warning = $this->ticket($this->now - 9 * HOURSECS);

        $breached = $this->page('view=all&sla=1&sort=sla', 0);
        $this->assertSame([$breach, $stale, $closed], $breached['ids']);
        $this->assertSame(3, $breached['total']);

        $warnings = $this->page('view=all&sla=2&sort=sla', 0);
        $this->assertSame([$warning], $warnings['ids']);
        $this->assertSame(1, $warnings['total']);
    }

    /**
     * A page past the end is empty and still reports the total.
     */
    public function test_a_page_past_the_end_is_empty(): void {
        $this->mixed_view();

        $result = $this->page('view=all&sort=sla', 9);

        $this->assertSame([], $result['ids']);
        $this->assertSame(130, $result['total']);
    }
}
