# 工具機生產與精度履歷管理系統

現場人員可以從同一個網站查詢 CNC 設備的運轉狀態、逐台核對製程工時，並追蹤每次精度補償的變化。製程工程師也能把原始和調整後的 NC 程式放在同一個案件中，比較加工時間與成本。

## 網站功能導覽

以下九張圖擷取自實際網站介面。截圖使用示範資料，機號、量測值與加工成本都只用來說明操作方式。

[總覽](#overview) · [機連網](#network) · [資料視覺化](#analytics) · [生產履歷](#production) · [精度履歷](#precision) · [加工製程優化](#optimization)

<a id="overview"></a>
### 1. 總覽

先看機台數、歷史紀錄數和最後更新時間，再往下查每筆狀態的開始時間與持續分鐘數。畫面中的「已連線」表示網站成功讀取資料庫，機台當下是否運轉仍需核對紀錄時間。

![總覽顯示四台機台、十六筆歷史紀錄與狀態清單](docs/screenshots/overview.png)

<a id="network"></a>
### 2. 機連網

左圖統計各狀態出現幾次，右圖加總持續時間。範例中四種狀態各出現 4 次，但 Running 累計 924 分鐘，占記錄時間的 64.2%。只比較次數，會看不出這個差異。

![機連網並列歷史狀態筆數及累計時間](docs/screenshots/monitor.png)

<a id="analytics"></a>
### 3. 資料視覺化

選擇機台、單日或日期區間，就能比較各台設備的時間分布。綠色代表運轉，黃色代表暫停，紅色代表警報，灰色代表離線。

![四台 CNC 的狀態時間堆疊長條圖與篩選器](docs/screenshots/states.png)

切換到「稼動率」後，系統以運轉分鐘數除以已記錄的總分鐘數。CNC-01 在 360 分鐘內運轉 300 分鐘，稼動率為 83.3%。沒有紀錄的時段不計入分母。

![切換到稼動率後，四台設備各自顯示運轉時間占比](docs/screenshots/utilization.png)

<a id="production"></a>
### 4. 工具機設備生產履歷

展開 CNC-01，就能逐筆核對工時。三筆組裝紀錄合計 6 小時，其中 1 小時標記為「已跳過」，所以計入 5 小時。CNC-04 則有一筆工時缺漏，可用「待核對」篩選找出來。

![依機號分組的工時清單與 CNC-01 展開後的原始和計入工時](docs/screenshots/hours.png)

下方圖表分別顯示生產狀態、製程標準工時與各機型設備數。標準工時是製程的參考值，實際工時則來自上方各機號的履歷。

![生產狀態分布、標準工時及機型設備數](docs/screenshots/models.png)

<a id="precision"></a>
### 5. 加工設備精度履歷

選取機台和感測器後，系統依資料建立時間（created_at）由新到舊列出第四軸與第五軸的補正值。補登歷史資料時，建立時間可能晚於實際量測時間。

![CNC-01 與示範感測器的十筆精度補償紀錄](docs/screenshots/precision.png)

在「資料視覺化」選取相同的機台、感測器及旋轉軸，就能沿時間軸比較各組補正值，再回到履歷查閱特定時間的原始數字。

![同一設備第四軸兩組補正值隨時間變化的折線圖](docs/screenshots/trend.png)

<a id="optimization"></a>
### 6. 加工製程優化

分別輸入廠商原始條件與調整條件，再切換至「成果比較」。藍色表示原始值，綠色表示調整值。範例中加工時間由 60 分鐘降至 48 分鐘，成本由 1,500 元降至 1,200 元，兩者都減少 20%。

![加工時間、轉速、進給、刀具數及成本的前後比較](docs/screenshots/comparison.png)

系統可從 NC 程式擷取轉速、進給與刀具資訊。加工時間和成本需由使用者輸入實測或 CAM 結果，圖中的改善幅度僅代表這組示範數據。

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
