<?php

/**
 * -------------------------------------------------------------------------
 * Credit plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Credit.
 *
 * Credit is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Credit is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Credit. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @author    François Legastelois
 * @copyright Copyright (C) 2017-2023 by Credit plugin team.
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/credit
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Credit\Tests\Units;

use CommonITILActor;
use CommonITILObject;
use Entity;
use Glpi\Tests\DbTestCase;
use ITILSolution;
use PluginCreditEntity;
use PluginCreditTicket;
use Session;
use Ticket;
use Ticket_User;
use User;

final class TicketValidationTest extends DbTestCase
{
    private function createTicket(array $extra = []): Ticket
    {
        return $this->createItem(Ticket::class, array_merge([
            'name'        => 'Credit test ticket',
            'content'     => 'Credit test content',
            'entities_id' => 0,
        ], $extra));
    }

    private function createCreditVoucher(array $extra = []): PluginCreditEntity
    {
        $input = array_merge([
            'name'                    => 'Credit test voucher',
            'entities_id'             => 0,
            'is_active'               => 1,
            'quantity'                => 10,
            'overconsumption_allowed' => 0,
            'low_credit_alert'        => -1,
        ], $extra);

        return $this->createItem(PluginCreditEntity::class, $input, ['begin_date', 'end_date']);
    }

    public function testConsumeVoucherOnSolvedTicketFromSolutionHook(): void
    {
        $this->login('glpi', 'glpi');

        $tech = new User();
        $this->assertTrue($tech->getFromDBByCrit(['name' => 'tech']));

        $ticket = $this->createTicket();
        $credit = $this->createCreditVoucher();

        $this->createItem(Ticket_User::class, [
            'tickets_id' => $ticket->getID(),
            'users_id'   => $tech->getID(),
            'type'       => CommonITILActor::ASSIGN,
        ]);

        $this->assertTrue($ticket->update([
            'id'     => $ticket->getID(),
            'status' => CommonITILObject::SOLVED,
        ]));

        $this->login('tech', 'tech');

        $solution = new ITILSolution();
        $solution->fields = [
            'itemtype' => Ticket::class,
            'items_id' => $ticket->getID(),
        ];
        $solution->input = [
            'plugin_credit_consumed_voucher' => 1,
            'plugin_credit_entities_id'      => $credit->getID(),
            'plugin_credit_quantity'         => 1,
        ];

        PluginCreditTicket::consumeVoucher($solution);

        $this->assertSame(1, countElementsInTable(PluginCreditTicket::getTable(), [
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $credit->getID(),
            'consumed'                  => 1,
            'users_id'                  => $tech->getID(),
        ]));
    }

    public function testPrepareInputForAddRejectsOutOfWindowVouchers(): void
    {
        $this->login('glpi', 'glpi');

        $ticket = $this->createTicket();
        $future_credit = $this->createCreditVoucher([
            'name'       => 'Future credit test voucher',
            'begin_date' => date('Y-m-d', strtotime('+1 day')),
        ]);
        $expired_credit = $this->createCreditVoucher([
            'name'     => 'Expired credit test voucher',
            'end_date' => date('Y-m-d', strtotime('-1 day')),
        ]);

        $credit_ticket = new PluginCreditTicket();

        $this->assertFalse($credit_ticket->prepareInputForAdd([
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $future_credit->getID(),
            'consumed'                  => 1,
            'users_id'                  => Session::getLoginUserID(),
        ]));

        $this->assertFalse($credit_ticket->prepareInputForAdd([
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $expired_credit->getID(),
            'consumed'                  => 1,
            'users_id'                  => Session::getLoginUserID(),
        ]));
        // Identical session messages are deduplicated.
        $this->hasSessionMessages(ERROR, [
            'Selected credit voucher is not available for this ticket.',
        ]);
    }

    public function testPrepareInputForAddAllowsOverconsumptionWhenAllowed(): void
    {
        $this->login('glpi', 'glpi');

        $ticket = $this->createTicket();
        $credit = $this->createCreditVoucher([
            'quantity'                => 1,
            'overconsumption_allowed' => 1,
        ]);

        $credit_ticket = new PluginCreditTicket();

        $input = $credit_ticket->prepareInputForAdd([
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $credit->getID(),
            'consumed'                  => 2,
            'users_id'                  => Session::getLoginUserID(),
        ]);

        $this->assertIsArray($input);
        $this->hasSessionMessages(WARNING, ['Quantity consumed exceeds remaining credits: 1']);
    }

    public function testPrepareInputForAddRejectsOverconsumptionWhenNotAllowed(): void
    {
        $this->login('glpi', 'glpi');

        $ticket = $this->createTicket();
        $credit = $this->createCreditVoucher([
            'quantity'                => 1,
            'overconsumption_allowed' => 0,
        ]);

        $credit_ticket = new PluginCreditTicket();

        $this->assertFalse($credit_ticket->prepareInputForAdd([
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $credit->getID(),
            'consumed'                  => 2,
            'users_id'                  => Session::getLoginUserID(),
        ]));
        $this->hasSessionMessages(ERROR, ['Quantity consumed exceeds remaining credits: 1']);
    }

    public function testPrepareInputForUpdateWithinAdjustedRemainingBudget(): void
    {
        $this->login('glpi', 'glpi');

        $ticket = $this->createTicket();
        $credit = $this->createCreditVoucher(['quantity' => 5]);

        $credit_ticket = new PluginCreditTicket();
        $this->assertGreaterThan(0, (int) $credit_ticket->add([
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $credit->getID(),
            'consumed'                  => 3,
            'users_id'                  => Session::getLoginUserID(),
        ]));

        // Total consumed for the voucher (3) already accounts for this record, so
        // updating it to 4 must be validated against the budget with the previous
        // 3 deducted (5 - 0 = 5 remaining), not against the raw total (5 - 3 = 2).
        $this->assertTrue($credit_ticket->update([
            'id'       => $credit_ticket->getID(),
            'consumed' => 4,
        ]));

        $this->assertSame(4, (int) $credit_ticket->fields['consumed']);
    }

    public function testPrepareInputForUpdateKeepsConsumptionEditableOnUnavailableVoucher(): void
    {
        $this->login('glpi', 'glpi');

        $ticket = $this->createTicket();
        $credit = $this->createCreditVoucher(['quantity' => 5]);

        $credit_ticket = new PluginCreditTicket();
        $this->assertGreaterThan(0, (int) $credit_ticket->add([
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $credit->getID(),
            'consumed'                  => 1,
            'users_id'                  => Session::getLoginUserID(),
        ]));

        // Voucher deactivated and expired after the consumption was recorded.
        $this->assertTrue($credit->update([
            'id'        => $credit->getID(),
            'is_active' => 0,
            'end_date'  => date('Y-m-d', strtotime('-1 day')),
        ]));

        $this->assertTrue($credit_ticket->update([
            'id'       => $credit_ticket->getID(),
            'consumed' => 2,
        ]));
        $this->assertSame(2, (int) $credit_ticket->fields['consumed']);

        // Moving the consumption onto an unavailable voucher is still refused.
        $other_credit = $this->createCreditVoucher(['is_active' => 0]);
        $this->assertFalse($credit_ticket->update([
            'id'                        => $credit_ticket->getID(),
            'plugin_credit_entities_id' => $other_credit->getID(),
        ]));
        $this->hasSessionMessages(ERROR, ['Selected credit voucher is not available for this ticket.']);
    }

    public function testPrepareInputForUpdateAllowsLoweringOverconsumedConsumption(): void
    {
        $this->login('glpi', 'glpi');

        // Consumptions recorded while the voucher was unlimited, then its sold quantity is cut to 10.
        $credit = $this->createCreditVoucher(['quantity' => 0]);
        $credit_ticket = new PluginCreditTicket();
        foreach ([12, 5] as $consumed) {
            $this->assertGreaterThan(0, (int) $credit_ticket->add([
                'tickets_id'                => $this->createTicket()->getID(),
                'plugin_credit_entities_id' => $credit->getID(),
                'consumed'                  => $consumed,
                'users_id'                  => Session::getLoginUserID(),
            ]));
        }
        $this->assertTrue($credit->update(['id' => $credit->getID(), 'quantity' => 10]));

        // Sold 10, others 12, this row 5: lowering it to 3 reduces the overconsumption.
        $this->assertTrue($credit_ticket->update(['id' => $credit_ticket->getID(), 'consumed' => 3]));
        $this->assertSame(3, (int) $credit_ticket->fields['consumed']);

        // Raising it back is still refused.
        $this->assertFalse($credit_ticket->update(['id' => $credit_ticket->getID(), 'consumed' => 4]));
        $this->hasSessionMessages(ERROR, ['Quantity consumed exceeds remaining credits: 0']);
    }

    public function testVoucherMustBeVisibleFromTicketEntity(): void
    {
        $this->login('glpi', 'glpi');

        $child = $this->createItem(Entity::class, ['name' => 'Credit child entity', 'entities_id' => 0]);
        $sibling = $this->createItem(Entity::class, ['name' => 'Credit sibling entity', 'entities_id' => 0]);
        // Reload the session so the new entities are in the active entities.
        $this->login('glpi', 'glpi');

        $ticket = $this->createTicket(['entities_id' => $child->getID()]);
        $sibling_credit = $this->createCreditVoucher(['entities_id' => $sibling->getID()]);
        $parent_credit = $this->createCreditVoucher(['is_recursive' => 0]);
        $recursive_parent_credit = $this->createCreditVoucher(['is_recursive' => 1]);

        $credit_ticket = new PluginCreditTicket();
        $input = fn(PluginCreditEntity $credit) => [
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $credit->getID(),
            'consumed'                  => 1,
            'users_id'                  => Session::getLoginUserID(),
        ];

        $this->assertFalse($credit_ticket->prepareInputForAdd($input($sibling_credit)));
        $this->assertFalse($credit_ticket->prepareInputForAdd($input($parent_credit)));
        $this->hasSessionMessages(ERROR, ['Selected credit voucher is not available for this ticket.']);

        $this->assertIsArray($credit_ticket->prepareInputForAdd($input($recursive_parent_credit)));
    }

    public function testActiveFilterCanIncludeNotYetStartedVouchers(): void
    {
        $this->login('glpi', 'glpi');

        $credit = $this->createCreditVoucher(['begin_date' => date('Y-m-d', strtotime('+1 month'))]);
        $table = PluginCreditEntity::getTable();

        $this->assertSame(0, countElementsInTable($table, ['id' => $credit->getID()] + PluginCreditEntity::getActiveFilter()));
        $this->assertSame(1, countElementsInTable($table, ['id' => $credit->getID()] + PluginCreditEntity::getActiveFilter(false)));
    }
}
