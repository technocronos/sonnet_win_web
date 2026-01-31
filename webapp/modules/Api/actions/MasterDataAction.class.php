<?php

/**
 * マスターデータを取得するAPIアクション
 */
class MasterDataAction extends SmfBaseAction {

    /**
     * マスターデータを取得して返す
     */
    protected function doExecute($params) {

        $result = array();
        $result['result'] = 'ok';

        // データベース接続用DAO（デフォルト）。getMasterTableNames内ではDBごとにDAOを作成する。
        $dao = new DataAccessObject('default');

        // すべてのデータベースから_masterで終わるテーブル名を取得
        $masterTables = $this->getMasterTableNames($dao);

        // 各マスターテーブルのデータを取得
        foreach($masterTables as $tableName) {
            try {
                $data = $this->getMasterData($dao, $tableName);
                if($data !== null) {
                    $result['masters'][$tableName] = $data;
                }
            } catch(Exception $e) {
                // エラーが発生したテーブルはスキップ
                error_log("Failed to get master data from {$tableName}: " . $e->getMessage());
            }
        }

        // character_infoテーブルからIDがマイナスのもののみを取得
        try {
            $characterData = $this->getCharacterInfoMonsters($dao);
            if($characterData !== null) {
                $result['masters']['character_info'] = $characterData;
            }
        } catch(Exception $e) {
            error_log("Failed to get character_info monsters: " . $e->getMessage());
        }

        return $result;
    }

    /**
     * データベースから_masterで終わるテーブル名を取得
     */
    private function getMasterTableNames($dao) {
        $tables = array();

        // すべてのデータベース設定を取得
        global $DATABASE_SPEC;
        
        foreach($DATABASE_SPEC as $dbName => $dbSpec) {
            try {
                // データベース接続用のDAOを作成
                $dbDao = new DataAccessObject($dbName);
                
                // SHOW TABLESクエリを実行
                $sql = "SHOW TABLES";
                $rows = $dbDao->getAll($sql);
                
                // テーブル名のカラム名を取得（データベースによって異なる可能性がある）
                $tableNameKey = 'Tables_in_' . $dbSpec['database'];
                if(count($rows) > 0 && !isset($rows[0][$tableNameKey])) {
                    // 別の形式の可能性があるので、最初のキーを使用
                    $keys = array_keys($rows[0]);
                    if(count($keys) > 0) {
                        $tableNameKey = $keys[0];
                    }
                }
                
                // _masterで終わるテーブル名を抽出
                foreach($rows as $row) {
                    $tableName = $row[$tableNameKey];
                    if(substr($tableName, -7) === '_master') {
                        $tables[] = $tableName;
                    }
                }
            } catch(Exception $e) {
                // エラーが発生したデータベースはスキップ
                error_log("Failed to get tables from database {$dbName}: " . $e->getMessage());
            }
        }

        // 重複を削除してソート
        $tables = array_unique($tables);
        sort($tables);

        return $tables;
    }

    /**
     * 指定されたマスターテーブルのデータを取得
     */
    private function getMasterData($dao, $tableName) {
        // すべての_masterテーブルは共通で「全件SELECT」で取得する。
        // Serviceクラス名の推測・autoload には依存しないようにする。
        try {
            // テーブルがどのデータベースにあるかを確認
            global $TABLE_DATABASE, $DATABASE_SPEC;
            $dbName = isset($TABLE_DATABASE[$tableName]) ? $TABLE_DATABASE[$tableName] : 'default';
            if(is_array($dbName)) {
                $dbName = $dbName['master'];
            }
            
            $dbDao = new DataAccessObject($dbName, $tableName);
            $sql = "SELECT * FROM {$tableName}";
            return $dbDao->getAll($sql);
        } catch(Exception $e) {
            throw new MojaviException("Failed to get data from {$tableName}: " . $e->getMessage());
        }
    }

    /**
     * character_infoテーブルからIDがマイナスのもの（モンスター）のみを取得
     */
    private function getCharacterInfoMonsters($dao) {
        // character_infoテーブルの主キーを確認（通常はcharacter_id）
        // テーブルがどのデータベースにあるかを確認
        global $TABLE_DATABASE, $DATABASE_SPEC;
        $dbName = isset($TABLE_DATABASE['character_info']) ? $TABLE_DATABASE['character_info'] : 'default';
        if(is_array($dbName)) {
            $dbName = $dbName['master'];
        }
        
        $dbDao = new DataAccessObject($dbName, 'character_info');
        $sql = "SELECT * FROM character_info WHERE character_id < 0";
        return $dbDao->getAll($sql);
    }

    /**
     * テーブル名からServiceクラス名を推測
     */
    private function tableNameToServiceName($tableName) {
        // テーブル名を単語に分割（アンダースコア区切り）
        $words = explode('_', $tableName);
        
        // 各単語の最初の文字を大文字に変換
        $serviceName = '';
        foreach($words as $word) {
            $serviceName .= ucfirst($word);
        }
        
        // Serviceを追加
        $serviceName .= 'Service';
        
        return $serviceName;
    }
}
