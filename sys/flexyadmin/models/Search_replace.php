<?php

/** \ingroup models
 * Zoekt/vervangt items in de database
 *
 * @author: Jan den Besten
 * @copyright: (c) Jan den Besten
 */

class Search_replace extends CI_Model
{

    /**
     * De tabellen waarin de vervangingen mogen plaatsvinden
     */
    private $table_types = array('tbl', 'res');

    /**
     * De tekstvelden waar de vervangingen mogen plaatsvinden
     */
    private $field_types = array('txt');

    /**
     * Media velden waar de vervangingen mogen plaatsvinden
     */
    private $media_types = array('media', 'medias');

    private $langRegex = '';


    public function __construct()
    {
        parent::__construct();
        $this->load->model('log_activity');
        $this->config->load('menu', 'menu');
        $menu_config = $this->config->item('menu');
        $languages = el('languages', $menu_config);
        if (is_array($languages) and count($languages) > 1) {
            $languagesRegex = implode('/|', $languages) . '/|';
            $languagesRegex = str_replace('/', '\/', $languagesRegex);
            $this->langRegex = $languagesRegex;
        }
    }


    /**
     * Vervangt tekst in de hele database in bepaald veldsoorten
     *
     * @param string $search
     * @param string $replace
     * @param string $types Veldsoorten
     * @param boolean $regex [FALSE]
     * @return void
     * @author Jan den Besten
     */
    public function replace_all($search, $replace, $types = 'txt', $regex = false)
    {
        if (empty($search)) return FALSE;
        if (!is_array($types)) $types = array($types);
        $result = FALSE;
        $tables = $this->data->list_tables();
        $tables = filter_by($tables, 'tbl_');
        foreach ($tables as $table) {
            $type = get_prefix($table);
            if (in_array($type, $this->table_types)) {
                $fields = $this->db->list_fields($table);
                foreach ($fields as $field) {
                    $pre = get_prefix($field);
                    // Only in set field types
                    if (in_array($pre, $types)) {
                        if ($result===false) {
                            $result = [];
                        }
                        $result[$table] = $this->replace_in($search, $replace, $table, $field, $regex);
                    }
                }
            }
        }
        return $result;
    }


    /**
     * Vervangt tekst in bepaald veld van bepaalde tabel
     *
     * @param string $table
     * @param string $field
     * @param string $search
     * @param string $replace
     * @param boolean $regex [FALSE]
     * @return array
     * @author Jan den Besten
     */
    public function replace_in($search, $replace, $table, $field, $regex = FALSE)
    {
        if (is_string($search)) $search = trim($search);
        if (empty($search)) return FALSE;
        $result = FALSE;
        $this->db->select("id,$field");
        $this->db->where("$field !=", "");
        $query = $this->db->get($table);
        foreach ($query->result_array() as $row) {
            $id  = $row["id"];
            $txt = $row[$field];
            if ($regex) {
                $newtxt = preg_replace($search, $replace, $txt);
            } else {
                $newtxt = str_replace($search, $replace, $txt);
            }
            // medias?
            if (get_prefix($field) === 'medias') {
                $newtxt = trim($newtxt, '| ');
            }
            // Update in database if changed
            $changed = ($txt != $newtxt);
            if ($changed) {
                $this->data->table($table)->update(array($field => $newtxt), $id);
                if ($result === FALSE) $result = [];
                $result[] = array('table' => $table, 'id' => $id, 'field' => $field);
            }
        }
        $query->free_result();
        $this->log_activity->add('replace', json_encode(array('search' => $search, 'replace' => $replace, 'result' => $result)), $table, $field);
        return $result;
    }


    /**
     * Test if text is found
     *
     * @param string $text
     * @param array $fields[''] Fields to find in
     * @return bool TRUE if found
     * @author Jan den Besten
     */
    public function has_text($text, $fields = '')
    {
        $found = FALSE;
        if (is_string($fields)) $fields = explode('|', $fields);
        foreach ($fields as $field) {
            $table = get_prefix($field, '.');
            $field = remove_prefix($field, '.');
            $this->data->table($table)->select($field);
            $this->data->find($text, $field);
            $row = $this->data->get_row();
            $found = (!empty($row));
            if ($found) break;
        }
        return $found;
    }


    /**
     * Vervangt alle bestandsnamen en afbeeldingen
     *
     * @param string $path Map waar te vervangen bestand in zit
     * @param array $search Te zoeken bestandsnaam, of een array van meerdere te zoeken/vervangen bestanden
     * @param string $replace['']
     * @return array Resultaten
     * @author Jan den Besten
     */
    public function media($path, $search, $replace = '')
    {
        if (empty($path) or empty($search)) return FALSE;
        $search = str_replace('.', '\.', $search);
        if (empty($replace)) {
            $search = array(
                '/<img.*src=\".*' . $path . '\/' . $search . '\".*>/uU',
                '/^' . $search . '/uU',   // start van media veld
                '/\|' . $search . '/uU',  // ergens in een medias veld
            );
        } else {
            $search  = array(
                '/<img(.*)src=\"(.*)' . $path . '\/' . $search . '\"(.*)>/uU',
                '/^' . $search . '/uU',   // start van media veld
                '/\|' . $search . '/uU',  // ergens in een medias veld
            );
            $replace = array(
                '<img$1src="$2' . $path . '/' . $replace . '"$3>',
                $replace,
                '|' . $replace,
            );
        }

        return $this->replace_all($search, $replace, array_merge($this->field_types, $this->media_types), true);
    }

    /**
     * Vervangt alle links in alle teksten van de database (in alle content tabellen)
     *
     * @param string $search Te zoeken link
     * @param string $replace Te vervangen in...
     * @return array Resultaat
     * @author Jan den Besten
     */
    public function links($search, $replace = '')
    {
        if (empty($search)) return FALSE;

        // In link_ velden
        $result_link = $this->replace_all($search, $replace, 'link');
        if (!$result_link) $result_link = array();

        // In txt_ velden
        $search = str_replace(array('/', '.'), array('\/', '\.'), $search);
        if (empty($replace)) {
            $search = array('/<a.*href=\"' . $search . '\".*>(.*)<\/a>/uU');
            $replace = array('$1');
        } else {
            $search  = array('/<a(.*)href=\"' . $search . '\"(.*)>/uU');
            $replace = array('<a$1href="' . $replace . '"$2>');
        }

        $result_txt = $this->replace_all($search, $replace, $this->field_types, true);

        return array_merge($result_link, $result_txt);
    }
}
