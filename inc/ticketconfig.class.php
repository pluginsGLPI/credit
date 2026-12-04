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
use Glpi\Config\ConfigContainer;

class PluginCreditTicketConfig extends CommonDBTM
{
    public static string $rightname = 'plugin_credit_ticketconfig';

    public const TICKET_TAB  = 1024;
    public const TICKET_FORM = 2048;

    public static function getTypeName($nb = 0)
    {
        return _sn('Default voucher', 'Default voucher', $nb, 'credit');
    }

    public static function getIcon()
    {
        return 'ti ti-coins';
    }

    /**
     * Get default credit for ticket and itemtype
     *
     * @param int     $ticket_id
     * @param string  $itemtype
     *
     * @return null|int
     */
    public static function getDefaultForTicket($ticket_id, $itemtype)
    {
        $ticket_config = new self();
        $ticket_config->getFromDBByCrit(['tickets_id' => $ticket_id]);

        $voucher_id = null;
        switch ($itemtype) {
            case ITILFollowup::getType():
                $voucher_id = $ticket_config->fields['plugin_credit_entities_id_followups'] ?? null;
                break;

            case TicketTask::getType():
                $voucher_id = $ticket_config->fields['plugin_credit_entities_id_tasks'] ?? null;
                break;

            case ITILSolution::getType():
                $voucher_id = $ticket_config->fields['plugin_credit_entities_id_solutions'] ?? null;
                break;
        }

        $criteria = array_merge(
            ['id' => $voucher_id],
            PluginCreditEntity::getActiveFilter(),
        );
        if (countElementsInTable(PluginCreditEntity::getTable(), $criteria) === 0) {
            $voucher_id = null;
        }

        return $voucher_id ?: null;
    }


    /**
     * Show default credit option ticket
     *
     * @param Ticket $ticket
     * @param bool $embed_in_ticket_form
     */
    public static function showForTicket(Ticket $ticket, bool $embed_in_ticket_form = false)
    {

        if ($embed_in_ticket_form && !Session::haveRight(self::$rightname, self::TICKET_FORM)) {
            return;
        }
        if (!$embed_in_ticket_form && !Session::haveRight(self::$rightname, self::TICKET_TAB)) {
            return;
        }

        //load ticket configuration
        $ticket_config = new PluginCreditTicketConfig();
        if (!$ticket->isNewItem()) {
            $ticket_config->getFromDBByCrit(["tickets_id" => $ticket->getID()]);
        }

        if ($embed_in_ticket_form) {
            /** @var ConfigContainer $CFG_GLPI */
            global $CFG_GLPI;

            $uncollapsed = (importArrayFromDB($CFG_GLPI->getSafeConfig()['itil_layout'])['items']['plugin-credit-ticket-config'] ?? 'true') == 'true';
        } else {
            $form_url = self::getFormUrl();
        }

        TemplateRenderer::getInstance()->display('@credit/tickets/config.html.twig', [
            'embed_in_ticket_form' => $embed_in_ticket_form,
            'uncollapsed'          => $uncollapsed ?? false,
            'type_name'            => self::getTypeName(),
            'creditentitytype'     => PluginCreditEntity::class,
            'condition'            => PluginCreditEntity::getActiveFilterForTicket($ticket),
            'entity_id'            => $ticket->getEntityID(),
            'ticket'               => $ticket,
            'ticket_config'        => $ticket_config,
            'form_url'             => $form_url ?? '',
        ]);
    }

    public function prepareInputForAdd($input)
    {
        return parent::prepareInputForAdd($this->removeUnusableDefaults($input));
    }

    public function prepareInputForUpdate($input)
    {
        return parent::prepareInputForUpdate($this->removeUnusableDefaults($input));
    }

    /**
     * Reset default vouchers that cannot be used for the ticket type.
     *
     * @param array $input
     *
     * @return array
     */
    private function removeUnusableDefaults(array $input): array
    {
        if (array_key_exists('_ticket_type', $input)) {
            $ticket_type = (int) $input['_ticket_type'];
        } else {
            $ticket = new Ticket();
            $tickets_id = $input['tickets_id'] ?? $this->fields['tickets_id'] ?? 0;
            if (!$ticket->getFromDB((int) $tickets_id)) {
                return $input;
            }
            $ticket_type = (int) $ticket->fields['type'];
        }

        $config_fields = [
            'plugin_credit_entities_id_followups',
            'plugin_credit_entities_id_tasks',
            'plugin_credit_entities_id_solutions',
        ];
        foreach ($config_fields as $field) {
            if (
                array_key_exists($field, $input)
                && (int) $input[$field] !== 0
                && !PluginCreditEntity::canBeUsedForTicketType((int) $input[$field], $ticket_type)
            ) {
                $input[$field] = 0;
                Session::addMessageAfterRedirect(
                    __s('This credit voucher cannot be used for this type of ticket', 'credit'),
                    true,
                    WARNING,
                );
            }
        }

        return $input;
    }

    public static function updateConfig(Ticket $ticket)
    {
        if (!Session::haveRight(self::$rightname, self::TICKET_FORM)) {
            return;
        }

        $input = [];

        $config_fields = [
            'plugin_credit_entities_id_followups',
            'plugin_credit_entities_id_tasks',
            'plugin_credit_entities_id_solutions',
        ];
        foreach ($config_fields as $field) {
            if (array_key_exists($field, $ticket->input)) {
                $input[$field] = $ticket->input[$field];
            }
        }

        if ($input === []) {
            return;
        }
        $input['tickets_id'] = $ticket->getID();
        // Ticket type may be changed in the same form, and is not yet stored in DB on `pre_item_update`
        $input['_ticket_type'] = $ticket->input['type'] ?? $ticket->fields['type'] ?? 0;

        $ticket_config = new self();
        if ($ticket_config->getFromDBByCrit(['tickets_id' => $ticket->getID()])) {
            $ticket_config->update(['id' => $ticket_config->getID()] + $input);
        } else {
            $ticket_config->add($input);
        }
    }

    /**
     * Remove the default voucher options of a purged ticket.
     * Consumptions are kept: they still count against their voucher.
     */
    public static function cleanForTicket(Ticket $ticket): void
    {
        (new self())->deleteByCriteria(['tickets_id' => $ticket->getID()]);
    }

    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $table = self::getTable();

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        if (!$DB->tableExists($table)) {
            $query = <<<SQL
                CREATE TABLE IF NOT EXISTS `$table` (
                    `id` int {$default_key_sign} NOT NULL auto_increment,
                    `tickets_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `credit_default` tinyint NOT NULL DEFAULT '0',
                    `plugin_credit_entities_id_followups` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `plugin_credit_entities_id_tasks` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `plugin_credit_entities_id_solutions` int {$default_key_sign} NOT NULL DEFAULT '0',
                    PRIMARY KEY (`id`),
                    KEY `tickets_id` (`tickets_id`),
                    KEY `plugin_credit_entities_id_followups` (`plugin_credit_entities_id_followups`),
                    KEY `plugin_credit_entities_id_tasks` (`plugin_credit_entities_id_tasks`),
                    KEY `plugin_credit_entities_id_solutions` (`plugin_credit_entities_id_solutions`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;
SQL;
            $DB->doQuery($query);
        }

        // During 1.10.0 dev phase, fields were named differently and had no keys
        $migration->changeField($table, 'credit_default_followup', 'plugin_credit_entities_id_followups', "int {$default_key_sign} NOT NULL DEFAULT '0'");
        $migration->changeField($table, 'credit_default_task', 'plugin_credit_entities_id_tasks', "int {$default_key_sign} NOT NULL DEFAULT '0'");
        $migration->changeField($table, 'credit_default_solution', 'plugin_credit_entities_id_solutions', "int {$default_key_sign} NOT NULL DEFAULT '0'");
        $migration->migrationOneTable($table);
        $migration->addKey($table, 'plugin_credit_entities_id_followups');
        $migration->addKey($table, 'plugin_credit_entities_id_tasks');
        $migration->addKey($table, 'plugin_credit_entities_id_solutions');

        $migration->dropField($table, 'credit_default'); // Was created during dev phase of 1.10.0, then removed

        $migration->addKey($table, 'tickets_id');
    }

    public static function uninstall(Migration $migration)
    {
        $table = self::getTable();
        $migration->dropTable($table);
    }

    public function getRights($interface = 'central')
    {
        return [
            self::TICKET_TAB  => __('Update in ticket tab', 'credit'),
            self::TICKET_FORM => __('Update in ticket form', 'credit'),
        ];
    }
}
