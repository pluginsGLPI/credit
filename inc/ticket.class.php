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


use Glpi\Application\View\TemplateRenderer;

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

class PluginCreditTicket extends CommonDBTM
{
    public static string $rightname = 'ticket';

    public static function getTypeName($nb = 0)
    {
        return _sn('Credit voucher', 'Credit vouchers', $nb, 'credit');
    }

    public static function getIcon()
    {
        return 'ti ti-coins';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Ticket && $_SESSION['glpishow_count_on_tabs']) {
            $nb = self::countForItem($item);
            return self::createTabEntry(self::getTypeName($nb), $nb);
        }
        return self::getTypeName(Session::getPluralNumber());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Ticket) {
            self::showForTicket($item);
        }
        return true;
    }

    /**
     * @param $item    CommonDBTM object
     */
    public static function countForItem(CommonDBTM $item)
    {
        return countElementsInTable(self::getTable(), ['tickets_id' => $item->getID()]);
    }

    /**
     * Get all credit vouchers for a ticket.
     *
     * @param $ID           integer     tickets ID
     * @return array of vouchers
     */
    public static function getAllForTicket($ID): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $request = [
            'SELECT' => '*',
            'FROM'   => self::getTable(),
            'WHERE'  => [
                'tickets_id' => $ID,
            ],
            'ORDER'  => ['id DESC'],
        ];

        $vouchers = [];
        foreach ($DB->request($request) as $data) {
            $vouchers[$data['id']] = $data;
        }

        return $vouchers;
    }


    /**
     * Get all tickets for a credit vouchers.
     *
     * @param $ID           integer     plugin_credit_entities_id ID
     * @return array of vouchers
     */
    public static function getAllForCreditEntity($ID): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $request = [
            'SELECT' => '*',
            'FROM'   => self::getTable(),
            'WHERE'  => [
                'plugin_credit_entities_id' => $ID,
            ],
            'ORDER'  => ['id DESC'],
        ];

        $tickets = [];
        foreach ($DB->request($request) as $data) {
            $tickets[$data['id']] = $data;
        }

        return $tickets;
    }

    /**
     * Get consumed tickets for credit entity entry
     *
     * @param $ID integer PluginCreditEntity id
     */
    public static function getConsumedForCreditEntity($ID)
    {
        /** @var DBmysql $DB */
        global $DB;

        $tot   = 0;

        $request = [
            'SELECT' => ['SUM' => 'consumed as sum'],
            'FROM'   => self::getTable(),
            'WHERE'  => [
                'plugin_credit_entities_id' => $ID,
            ],
        ];

        $result = $DB->request($request);
        if ($row = $result->current()) {
            $tot = $row['sum'];
        }

        return $tot;
    }

    public static function canUpdateCreditsForTicket(Ticket $ticket): bool
    {
        if (Session::haveRight(Entity::$rightname, UPDATE)) {
            return true;
        }

        return $ticket->canEdit($ticket->getID())
            && !in_array($ticket->fields['status'], array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray()));
    }

    private static function checkInput(array $input, ?self $current_credit = null, bool $check_availability = true): array|false
    {
        $ticket_id = filter_var(
            $input['tickets_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if ($ticket_id === false) {
            Session::addMessageAfterRedirect(
                __s('Ticket is mandatory.', 'credit'),
                true,
                ERROR,
            );
            return false;
        }

        $credit_id = filter_var(
            $input['plugin_credit_entities_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if ($credit_id === false) {
            Session::addMessageAfterRedirect(
                __s('Credit voucher entity must be selected.', 'credit'),
                true,
                ERROR,
            );
            return false;
        }

        $consumed = filter_var(
            $input['consumed'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if ($consumed === false) {
            Session::addMessageAfterRedirect(
                __s('Credit voucher quantity must be greater than 0.', 'credit'),
                true,
                ERROR,
            );
            return false;
        }

        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticket_id)) {
            Session::addMessageAfterRedirect(
                __s('Ticket is mandatory.', 'credit'),
                true,
                ERROR,
            );
            return false;
        }

        $credit_entity = new PluginCreditEntity();
        $credit_criteria = ['id' => $credit_id];
        if ($check_availability) {
            $credit_criteria += getEntitiesRestrictCriteria('', '', $ticket->getEntityID(), true);
            $credit_criteria += PluginCreditEntity::getActiveFilter();
        }

        if (!$credit_entity->getFromDBByCrit($credit_criteria)) {
            Session::addMessageAfterRedirect(
                __s('Selected credit voucher is not available for this ticket.', 'credit'),
                true,
                ERROR,
            );
            return false;
        }

        if (!PluginCreditEntity::canConsumeVoucher($credit_entity->getID())) {
            Session::addMessageAfterRedirect(
                __s('You are not allowed to consume credits from the selected entity', 'credit'),
                true,
                ERROR,
            );
            return false;
        }

        if ($check_availability && !$credit_entity->isUsableForTicketType((int) $ticket->fields['type'])) {
            Session::addMessageAfterRedirect(
                __s('This credit voucher cannot be used for this type of ticket', 'credit'),
                true,
                ERROR,
            );
            return false;
        }

        $quantity_sold = (int) $credit_entity->fields['quantity'];
        $quantity_consumed = self::getConsumedForCreditEntity($credit_entity->getID());

        $same_voucher = $current_credit instanceof self
            && (int) $current_credit->fields['plugin_credit_entities_id'] === $credit_entity->getID();
        if ($same_voucher) {
            $quantity_consumed = max(0, $quantity_consumed - (int) $current_credit->fields['consumed']);
        }

        $quantity_remaining = max(0, $quantity_sold - $quantity_consumed);

        // Lowering a consumption on its own voucher never adds to an overconsumption.
        $is_decrease = $same_voucher && $consumed <= (int) $current_credit->fields['consumed'];

        if (!$is_decrease && 0 !== $quantity_sold && $quantity_remaining < $consumed) {
            $message = sprintf(
                __s('Quantity consumed exceeds remaining credits: %d', 'credit'),
                $quantity_remaining,
            );

            if ($credit_entity->getField('overconsumption_allowed')) {
                Session::addMessageAfterRedirect($message, true, WARNING);
            } else {
                Session::addMessageAfterRedirect($message, true, ERROR);
                return false;
            }
        }

        return [
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $credit_entity->getID(),
            'consumed'                  => $consumed,
        ];
    }

    public function prepareInputForAdd($input)
    {
        $validated_input = self::checkInput($input);
        if ($validated_input === false) {
            return false;
        }

        $input = $validated_input + $input;

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input += [
            'tickets_id'                => $this->fields['tickets_id'],
            'plugin_credit_entities_id' => $this->fields['plugin_credit_entities_id'],
            'consumed'                  => $this->fields['consumed'],
        ];

        // Availability only matters when moving the consumption to another ticket or voucher,
        // so consumptions on a since deactivated/expired voucher stay editable.
        $target_changed = (int) $input['tickets_id'] !== (int) $this->fields['tickets_id']
            || (int) $input['plugin_credit_entities_id'] !== (int) $this->fields['plugin_credit_entities_id'];

        $validated_input = self::checkInput($input, $this, $target_changed);
        if ($validated_input === false) {
            return false;
        }

        $input = $validated_input + $input;
        $input['users_id'] = $this->fields['users_id'];

        return $input;
    }

    /**
     * Show credit vouchers consumed for a ticket
     *
     * @param $ticket Ticket object
     */
    public static function showForTicket(Ticket $ticket)
    {
        /** @var DBmysql $DB */
        global $DB;

        $ID = $ticket->getField('id');
        if (!$ticket->can($ID, READ)) {
            return false;
        }

        $canedit = self::canUpdateCreditsForTicket($ticket);

        $number = self::countForItem($ticket);
        $rand   = mt_rand();

        $entries = [];

        if ($number) {
            if ($canedit) {
                $massiveactionparams = [
                    'num_displayed'    => min($number, $_SESSION['glpilist_limit']),
                    'container'        => 'mass' . self::class . $rand,
                    'itemtype'         => PluginCreditTicket::class,
                    'specific_actions' => [
                        'update'    => _x('button', 'Update'),
                        'purge'     => _x('button', 'Delete permanently'),
                    ],
                ];
            }
            $consumptions = self::getAllForTicket($ID);

            // Voucher names and user links are loaded once, not once per consumption.
            $voucher_names = [];
            $voucher_ids = array_unique(array_column($consumptions, 'plugin_credit_entities_id'));
            if ($voucher_ids !== []) {
                $vouchers = $DB->request([
                    'SELECT' => ['id', 'name'],
                    'FROM'   => PluginCreditEntity::getTable(),
                    'WHERE'  => ['id' => $voucher_ids],
                ]);
                foreach ($vouchers as $voucher) {
                    $voucher_names[$voucher['id']] = $voucher['name'];
                }
            }
            $showuserlink = Session::haveRight(User::$rightname, READ);
            $usernames = [];

            foreach ($consumptions as $data) {
                $users_id = $data['users_id'];
                $usernames[$users_id] ??= $showuserlink ? getUserLink($users_id) : getUserName($users_id);

                if (!empty($data['plugin_credit_types_id'])) {
                    $type = new PluginCreditType();
                    $type = $type->getById($data['plugin_credit_types_id']);
                    if ($type) {
                        $data['plugin_credit_types_id'] = $type->getLink();
                    }
                } else {
                    $data['plugin_credit_types_id'] = '';
                }

                $entries[] = array_merge($data, [
                    'id'                        => $data['id'],
                    'name'                      => (string) ($voucher_names[$data['plugin_credit_entities_id']] ?? '') !== ''
                        ? $voucher_names[$data['plugin_credit_entities_id']]
                        : NOT_AVAILABLE,
                    'plugin_credit_types_id'    => $data['plugin_credit_types_id'],
                    'date_creation'             => $data['date_creation'],
                    'users_id'                  => $usernames[$users_id],
                    'consumed'                  => $data['consumed'],
                    'itemtype'                  => PluginCreditTicket::class,
                ]);
            }
        }
        PluginCreditTicketConfig::showForTicket($ticket);

        TemplateRenderer::getInstance()->display('@credit/tickets/form.html.twig', [
            'rand'                  => $rand,
            'entity_id'             => $ticket->getEntityID(),
            'type_name'             => self::getTypeName(2),
            'creditentityclass'     => PluginCreditEntity::class,
            'form_url'              => self::getFormUrl(),
            'conditions'            => PluginCreditEntity::getActiveFilterForTicket($ticket),
            'canedit'               => $canedit,
            'ID'                    => $ID,
            'entries'               => $entries,
            'massiveactionparams'   => $massiveactionparams ?? [],
        ]);
    }

    /**
     * Display voucher consumption fields at the end of a ticket processing form.
     *
     * @param array $params Array with "item" and "options" keys
     *
     * @return void
     */
    public static function displayVoucherInTicketProcessingForm($params)
    {
        $item = $params['item'];

        if ($item instanceof Ticket) {
            echo PluginCreditTicketConfig::showForTicket($item, true);
            return;
        }

        if (
            !($item instanceof ITILSolution)
            && !($item instanceof TicketTask)
            && !($item instanceof ITILFollowup)
        ) {
            return;
        }

        if (!$item->isNewItem()) {
            // Do not display fields in item update form.
            return;
        }

        $ticket = null;
        if (
            array_key_exists('parent', $params['options'])
            && $params['options']['parent'] instanceof Ticket
        ) {
            // Ticket can be found in `parent` option for TicketTask.
            $ticket = $params['options']['parent'];
        } elseif (
            array_key_exists('item', $params['options'])
            && $params['options']['item'] instanceof Ticket
        ) {
            // Ticket can be found in `'item'` option for ITILFollowup and ITILSolution.
            $ticket = $params['options']['item'];
        }

        // No parent of type Ticket found, parent might we might be an another
        // type of CommonITILObject so we should exit here
        if ($ticket === null) {
            return;
        }

        // No voucher can be consumed for this ticket type in this entity
        if (!PluginCreditEntity::hasUsableVoucherForTicket($ticket)) {
            return;
        }

        $canedit = $ticket->canEdit($ticket->getID());
        if (
            in_array($ticket->fields['status'], Ticket::getSolvedStatusArray())
            || in_array($ticket->fields['status'], Ticket::getClosedStatusArray())
        ) {
            $canedit = false;
        }

        $entity_config = new PluginCreditEntityConfig();
        $entity_config->getFromDBByCrit(['entities_id' => $ticket->getEntityID()]);
        $consume = false;
        if ($item instanceof ITILSolution) {
            $consume = $entity_config->fields['consume_voucher_for_solutions'] ?? 0;
        } elseif ($item instanceof TicketTask) {
            $consume = $entity_config->fields['consume_voucher_for_tasks'] ?? 0;
        } else {
            $consume = $entity_config->fields['consume_voucher_for_followups'] ?? 0;
        }

        $rand = mt_rand();

        if ($canedit) {
            $default_credit = self::getDefaultVoucherForTicket($ticket, $item->getType());
            if ($default_credit != 0) {
                $max = PluginCreditEntity::getMaximumConsumptionForCredit($default_credit);
            }
        }

        TemplateRenderer::getInstance()->display('@credit/tickets/consume.html.twig', [
            'rand'                  => $rand,
            'consume'               => $consume,
            'default_credit'        => $default_credit ?? 0,
            'default_credit_max'    => $max ?? 0,
            'entity_id'             => $ticket->getEntityID(),
            'type_name'             => self::getTypeName(2),
            'condition'             => PluginCreditEntity::getActiveFilterForTicket($ticket),
            'creditentityclass'     => PluginCreditEntity::class,
            'plugin_credit_geturl'  => plugin_credit_geturl(),
        ]);
    }

    /**
     * Get the default credit voucher to consume on a ticket for the given itemtype.
     * Ticket default is used first, then entity default, as long as the voucher can be used for the ticket type.
     *
     * @param Ticket $ticket
     * @param string $itemtype ITILFollowup, TicketTask or ITILSolution
     *
     * @return int Voucher ID, 0 if none
     */
    public static function getDefaultVoucherForTicket(Ticket $ticket, string $itemtype): int
    {
        $candidates = [
            PluginCreditTicketConfig::getDefaultForTicket($ticket->getID(), $itemtype),
            PluginCreditEntityConfig::getDefaultForEntityAndType($ticket->getEntityID(), $itemtype),
        ];
        foreach ($candidates as $credit_id) {
            if ((int) $credit_id !== 0 && PluginCreditEntity::canBeUsedForTicket((int) $credit_id, $ticket)) {
                return (int) $credit_id;
            }
        }

        return 0;
    }

    /**
     * Display the detailled list of tickets on which consumption is declared.
     *
     * @param int $ID plugin_credit_entities_id
     */
    public static function displayConsumed($ID)
    {
        /** @var DBmysql $DB */
        global $DB;

        $consumed_credits = self::getConsumedForCreditEntity($ID);
        $tickets_data = [];

        if ($consumed_credits > 0) {
            // Tickets and categories come with the consumptions, in a single query.
            $iterator = $DB->request([
                'SELECT'    => [
                    'glpi_tickets.*',
                    'glpi_itilcategories.name AS credit_category_name',
                    'glpi_itilcategories.completename AS credit_category_completename',
                    self::getTable() . '.date_creation AS credit_date_creation',
                    self::getTable() . '.users_id AS credit_users_id',
                    self::getTable() . '.consumed AS credit_consumed',
                ],
                'FROM'      => self::getTable(),
                'LEFT JOIN' => [
                    'glpi_tickets' => [
                        'ON' => [
                            'glpi_tickets' => 'id',
                            self::getTable() => 'tickets_id',
                        ],
                    ],
                    'glpi_itilcategories' => [
                        'ON' => [
                            'glpi_itilcategories' => 'id',
                            'glpi_tickets' => 'itilcategories_id',
                        ],
                    ],
                ],
                'WHERE'     => [
                    self::getTable() . '.plugin_credit_entities_id' => $ID,
                ],
                'ORDER'     => [self::getTable() . '.id DESC'],
            ]);

            $showuserlink = Session::haveRight(User::$rightname, READ);
            $usernames = [];

            foreach ($iterator as $data) {
                $Ticket = new Ticket();
                $ticket_link = '';
                $status = '';
                $type = '';
                // The ticket may have been purged since the consumption.
                if ($data['id'] !== null) {
                    $Ticket->fields = $data;
                    $ticket_link = sprintf(
                        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                        htmlescape($Ticket->getLinkURL()),
                        htmlescape($Ticket->getNameID()),
                    );
                    $status = Ticket::getStatus($data['status']);
                    $type = Ticket::getTicketTypeName($data['type']);
                }

                $category = __('None');
                if ($data['credit_category_name'] !== null) {
                    $itilcat = new ITILCategory();
                    $itilcat->fields = [
                        'id'           => $data['itilcategories_id'],
                        'name'         => $data['credit_category_name'],
                        'completename' => $data['credit_category_completename'],
                    ];
                    $category = $itilcat->getName();
                }

                $users_id = $data['credit_users_id'];
                $usernames[$users_id] ??= $showuserlink ? getUserLink($users_id) : getUserName($users_id);

                $tickets_data[] = [
                    'ticket_link' => $ticket_link,
                    'status' => $status,
                    'type' => $type,
                    'category' => $category,
                    'date_creation' => $data['credit_date_creation'],
                    'username' => $usernames[$users_id],
                    'consumed' => $data['credit_consumed'],
                ];
            }
        }

        TemplateRenderer::getInstance()->display('@credit/tickets/consumed_details.html.twig', [
            'consumed_credits' => $consumed_credits,
            'tickets_data' => $tickets_data,
        ]);
    }

    /**
     * Test if consumed voucher is selected and add them.
     *
     * @param CommonDBTM $item Created item
     *
     * @return void
     */
    public static function consumeVoucher(CommonDBTM $item)
    {
        if (!count($item->input)) {
            return;
        }

        $ticketId = null;
        if (array_key_exists('tickets_id', $item->fields)) {
            // Ticket ID can be found in `tickets_id` field for TicketTask.
            $ticketId = $item->fields['tickets_id'];
        } elseif (
            array_key_exists('itemtype', $item->fields)
             && array_key_exists('items_id', $item->fields)
             && 'Ticket' == $item->fields['itemtype']
        ) {
            // Ticket ID can be found in `items_id` field for ITILFollowup and ITILSolution.
            $ticketId = $item->fields['items_id'];
        }

        $ticket = new Ticket();
        if (null === $ticketId || !$ticket->getFromDB($ticketId)) {
            return;
        }

        if (
            !is_numeric(Session::getLoginUserID(false))
            || !Session::haveRightsOr(Ticket::$rightname, [Ticket::STEAL, Ticket::OWN])
        ) {
            return;
        }

        if (
            !isset($item->input['plugin_credit_consumed_voucher'])
            || $item->input['plugin_credit_consumed_voucher'] != 1
        ) {
            return;
        }

        if (
            !isset($item->input['plugin_credit_entities_id'])
            || $item->input['plugin_credit_entities_id'] == 0
        ) {
            Session::addMessageAfterRedirect(
                __s('You must provide a credit voucher', 'credit'),
                true,
                ERROR,
            );
            return;
        }

        $input = [
            'tickets_id'                => $ticket->getID(),
            'plugin_credit_entities_id' => $item->input['plugin_credit_entities_id'] ?? null,
            'consumed'                  => $item->input['plugin_credit_quantity'] ?? null,
            'users_id'                  => Session::getLoginUserID(),
        ];
        $credit_ticket = new self();
        if ($credit_ticket->add($input)) {
            Session::addMessageAfterRedirect(
                __s('Credit voucher successfully added.', 'credit'),
                true,
                INFO,
            );
        }
    }

    public function rawSearchOptions()
    {
        $tab = parent::rawSearchOptions();

        $tab[] = [
            'id'       => 881,
            'table'    => self::getTable(),
            'field'    => 'date_creation',
            'name'     => __('Date consumed', 'credit'),
            'datatype' => 'date',
        ];

        $tab[] = [
            'id'       => 882,
            'table'    => self::getTable(),
            'field'    => 'consumed',
            'name'     => __('Quantity consumed', 'credit'),
            'datatype' => 'number',
            'min'      => 1,
            'max'      => 1000000,
            'step'     => 1,
            'toadd'    => [0 => __('Unlimited')],
        ];

        $tab[] = [
            'id'       => 883,
            'table'    => PluginCreditEntity::getTable(),
            'field'    => 'name',
            'name'     => PluginCreditEntity::getTypeName(Session::getPluralNumber()),
            'datatype' => 'dropdown',
        ];

        return $tab;
    }

    /**
     * Install all necessary table for the plugin
     *
     * @return boolean True if success
     */
    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table = self::getTable();

        if (!$DB->tableExists($table)) {
            $query = <<<SQL
                CREATE TABLE IF NOT EXISTS `$table` (
                    `id` int {$default_key_sign} NOT NULL auto_increment,
                    `tickets_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `plugin_credit_entities_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `date_creation` timestamp NULL DEFAULT NULL,
                    `consumed` int NOT NULL DEFAULT '0',
                    `users_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    PRIMARY KEY (`id`),
                    KEY `tickets_id` (`tickets_id`),
                    KEY `plugin_credit_entities_id` (`plugin_credit_entities_id`),
                    KEY `date_creation` (`date_creation`),
                    KEY `consumed` (`consumed`),
                    KEY `users_id` (`users_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;
SQL;
            $DB->doQuery($query);
        } else {
            // Fix #1 in 1.0.1 : change tinyint to int for tickets_id
            $migration->changeField($table, 'tickets_id', 'tickets_id', "int {$default_key_sign} NOT NULL DEFAULT 0");

            // Change tinyint to int
            $migration->changeField(
                $table,
                'plugin_credit_entities_id',
                'plugin_credit_entities_id',
                "int {$default_key_sign} NOT NULL DEFAULT 0",
            );
            $migration->changeField($table, 'users_id', 'users_id', "int {$default_key_sign} NOT NULL DEFAULT 0");

            //execute the whole migration
            $migration->executeMigration();
        }

        return true;
    }

    /**
     * Uninstall previously installed table of the plugin
     *
     * @return boolean True if success
     */
    public static function uninstall(Migration $migration)
    {
        $table = self::getTable();
        $migration->dropTable($table);

        return true;
    }
}
