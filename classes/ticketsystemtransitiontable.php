<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * Which status changes a person's roles allow in a queue. Pure: no database, no kernel; the caller loads the rows.
 *
 * A row says: a role may move a ticket of a queue from one status to another. The value "*" stands for every queue
 * (queue) or any current status (from_status). A queue is governed when any row names it or "*"; in a governed queue a
 * person may only do what the union of their roles' rows allows. Per role, rows naming the queue replace that role's
 * "*" rows. A role without rows allows nothing.
 */
class ticketsystemTransitionTable
{
    const ANY = '*';

    /** @var ticketsystemStatusSet */
    protected $set;
    /** @var array valid rows, each with role_id, queue, from_status, to_status */
    protected $rows = array();
    /** @var array rows that name a status the set does not have */
    protected $stale = array();
    /** @var array queues named by any row, stale or not */
    protected $queues = array();
    /** @var array "role|queue" pairs named by any row, stale or not */
    protected $roleQueues = array();

    /**
     * @param ticketsystemStatusSet $set
     * @param array $rows arrays with role_id, queue, from_status, to_status
     */
    public function __construct( ticketsystemStatusSet $set, array $rows )
    {
        $this->set = $set;
        foreach ( $rows as $row )
        {
            $row = array( 'role_id' => (int)$row['role_id'], 'queue' => (string)$row['queue'],
                          'from_status' => (string)$row['from_status'], 'to_status' => (string)$row['to_status'] );
            $this->queues[$row['queue']] = true;
            $this->roleQueues[$row['role_id'] . '|' . $row['queue']] = true;
            if ( ( $row['from_status'] !== self::ANY && !$set->has( $row['from_status'] ) ) || !$set->has( $row['to_status'] ) )
                $this->stale[] = $row;
            else
                $this->rows[] = $row;
        }
    }

    /**
     * Whether the rules of this table apply to the queue. A stale row, or a row of a role that was removed, still counts:
     * a governed queue stays governed rather than falling back to the wider rules of a queue without rows.
     */
    public function governs( $queue )
    {
        return isset( $this->queues[(string)$queue] ) || isset( $this->queues[self::ANY] );
    }

    /**
     * The statuses a person holding these roles may move a ticket to, in the order of the status set, without the
     * current one.
     *
     * @param string $queue
     * @param string $from the ticket's current status
     * @param int[] $roleIds
     * @return string[]
     */
    public function targets( $queue, $from, array $roleIds )
    {
        $queue = (string)$queue;
        $from = (string)$from;
        $allowed = array();
        foreach ( array_unique( array_map( 'intval', $roleIds ) ) as $roleId )
        {
            $own = $star = array();
            // A stale row for the queue still marks the role as restricted there.
            $hasOwn = $queue !== self::ANY && isset( $this->roleQueues[$roleId . '|' . $queue] );
            foreach ( $this->rows as $row )
            {
                if ( $row['role_id'] !== $roleId )
                    continue;
                $matches = $row['from_status'] === self::ANY || $row['from_status'] === $from;
                if ( $row['queue'] === $queue && $queue !== self::ANY )
                {
                    $hasOwn = true;
                    if ( $matches )
                        $own[$row['to_status']] = true;
                }
                elseif ( $row['queue'] === self::ANY )
                {
                    if ( $matches )
                        $star[$row['to_status']] = true;
                }
            }
            // A role's rows for the queue itself, even when none matches this status, replace its "*" rows.
            $allowed += $hasOwn ? $own : $star;
        }
        $out = array();
        foreach ( array_keys( $this->set->statuses ) as $status )
            if ( (string)$status !== $from && isset( $allowed[(string)$status] ) )
                $out[] = (string)$status;
        return $out;
    }

    /** Whether the roles may move a ticket of the queue from one status to the other. */
    public function allows( $queue, $from, $to, array $roleIds )
    {
        return in_array( (string)$to, $this->targets( $queue, $from, $roleIds ), true );
    }

    /** The rows that name a status the set does not have (they allow nothing). */
    public function stale()
    {
        return $this->stale;
    }

    /**
     * What the rules without a table offer: the statuses staff set by hand, "solved" for a person who may reply on a
     * ticket that is not done, "open again" for one who may reply on a resolved ticket that is not closed.
     *
     * @return array action ("set", "resolve", "reopen") => statuses
     */
    public static function todayTargets( ticketsystemStatusSet $set, $current, $isStaff, $mayReply )
    {
        return array(
            'set' => $isStaff ? $set->staffChoices : array(),
            'resolve' => $mayReply && $set->customerMayResolve( $current ) ? array( $set->role( 'Resolved' ) ) : array(),
            'reopen' => $mayReply && $set->customerMayReopen( $current ) ? array( $set->role( 'Reopen' ) ) : array(),
        );
    }

    /**
     * Rows that reproduce today's rules in one queue: staff roles may move from any status to each staff choice;
     * roles that may reply (staff roles too) may resolve what is not done and reopen what is resolved but not closed.
     *
     * @param int[] $staffRoleIds
     * @param int[] $replyRoleIds
     * @param string $queue
     * @return array rows with role_id, queue, from_status, to_status
     */
    public static function seed( ticketsystemStatusSet $set, array $staffRoleIds, array $replyRoleIds, $queue )
    {
        $rows = array();
        $add = function ( $roleId, $from, $to ) use ( &$rows, $queue ) {
            $rows[$roleId . '|' . $from . '|' . $to] = array( 'role_id' => (int)$roleId, 'queue' => (string)$queue,
                                                                'from_status' => (string)$from, 'to_status' => (string)$to );
        };
        foreach ( array_unique( array_map( 'intval', $staffRoleIds ) ) as $roleId )
            foreach ( $set->staffChoices as $status )
                $add( $roleId, self::ANY, $status );
        foreach ( array_unique( array_map( 'intval', $replyRoleIds ) ) as $roleId )
            foreach ( array_keys( $set->statuses ) as $status )
            {
                $status = (string)$status;
                if ( $set->customerMayResolve( $status ) )
                    $add( $roleId, $status, $set->role( 'Resolved' ) );
                if ( $set->customerMayReopen( $status ) )
                    $add( $roleId, $status, $set->role( 'Reopen' ) );
            }
        return array_values( $rows );
    }
}
