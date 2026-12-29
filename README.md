# 工具機生產與精度履歷管理系統

現場人員可以從同一個網站查詢 CNC 設備的運轉狀態、逐台核對製程工時，並追蹤每次精度補償的變化。製程工程師也能把原始和調整後的 NC 程式放在同一個案件中，比較加工時間與成本。

## 從機號追查一筆工時

假設機台 A 的組裝紀錄各為 2 小時和 3 小時，另有 1 小時標記為已跳過。生產履歷會顯示原始工時 6 小時、納入統計 5 小時。另一台機器即使也有「組裝」製程，工時仍會分開計算。遇到工時缺漏、負數或無法判定是否跳過的紀錄，可從「待核對」篩選查看。

| 頁面 | 可以查什麼 |
| --- | --- |
| [總覽](index.html) | 查看機型、設備數量與製程標準工時。 |
| [機連網](machine-connect.html) | 查看 CNC 狀態紀錄，追查設備運轉情形。 |
| [資料視覺化](analytics.html) | 切換單日或日期區間，檢視稼動率及 Alarm、Hold、Offline 等狀態。 |
| [工具機設備生產履歷](production-history.html) | 依機號展開製程，分辨納入統計、已跳過和待核對的紀錄。 |
| [精度履歷](precision-tracking.html) | 依資料建立時間（created_at）排列補償紀錄。匯入舊資料時，建立時間可能與實際量測時間不同。 |
| [加工製程優化](process-optimization.html) | 比較原始與調整後的 NC 程式，擷取轉速、進給和刀具資訊。時間與成本由使用者提供實測或 CAM 結果。 |

## 系統架構

瀏覽器以原生 JavaScript 向 [PHP API](api/) 取得 JSON。PHP 使用 PDO 讀寫 MariaDB，圖表直接取用資料庫紀錄。外部程式可透過獨立的 [factory_api](integrations/factory_api/) 匯入資料。

```mermaid
flowchart LR
    UI[網站六個頁面] --> API[網站 PHP API]
    API --> DB[(MariaDB)]
    Client[外部資料匯入程式] --> Import[factory_api]
    Import --> DB
```

## 使用 XAMPP 在本機啟動

1. 啟動 Apache 和 MySQL，確認 PHP 8 已啟用 pdo_mysql。先在本機限制 Apache 僅允許本機存取。
2. 建立空白資料庫 factory_system，選用 utf8mb4，透過 phpMyAdmin 匯入 [db/schema.sql](db/schema.sql)。內含 8 張空表，第一次開啟時沒有生產紀錄是正常的。請勿對既有正式資料庫重複匯入。
3. 伺服器可用 DB_HOST、DB_PORT、DB_NAME、DB_USER、DB_PASS 指定連線。開發預設為 127.0.0.1、3306、factory_system、root 與空密碼。部署時請改用專用帳號及密碼。
4. 在專案根目錄執行下列 PowerShell 指令。腳本會將網站複製到 C:\xampp\htdocs\web-nfu，若該處已有網站請先備份。

```powershell
.\deploy-local.ps1
```

開啟 [本機網站](http://localhost/web-nfu/)，再檢查 [儀表板 API](http://localhost/web-nfu/api/dashboard.php) 的 success 是否為 true。GitHub 上的 HTML 連結只能查看原始碼，實際操作需要 PHP 及資料庫。

## 外部資料匯入（選用）

僅在需要整合時，將 integrations/factory_api 複製至 C:\xampp\htdocs\factory_api。網站管理寫入限本機且須通過 CSRF 驗證。外部 API 使用獨立的權限機制，部分查詢與新增端點沒有內建登入驗證，請在 Apache 或反向代理限制來源與身分。更新和刪除需設定 FACTORY_API_KEY 並送出 X-API-Key 標頭。請勿將金鑰放入前端或版本庫。

先新增機型與機台，再建立製程，最後匯入生產紀錄。可保留來源主鍵 id，並用 machine_model_id、machine_id 和 process_id 對應關聯。製程允許同名，請用 ID 區分。

以下在 PowerShell 查詢示範機號，不會新增資料。

```powershell
Invoke-RestMethod -Method Post -Uri 'http://localhost/factory_api/lookup_record.php' -ContentType 'application/json' -Body '{"table":"machines","name":"DEMO-01"}'
```

## 測試

在專案根目錄以 Node.js 執行工時和圖表測試。PHP 測試會讀取本機 factory_system 的表結構，並在暫存表中驗證新增、修改與欄位規則。其他 HTTP 整合測試可能寫入資料，請使用獨立測試環境。

```powershell
node tests/machine_hours_test.js
node tests/chart_filters_test.js
C:\xampp\php\php.exe tests\records_test.php
```
