# 変更履歴

本ファイルはプラグインのすべてのバージョン変更を記録します。

## 2.12.0

- **`/wpsg/v1/inspect/fees` に `signup`（会員登録したときに実際に使われる会費を決める設定）を追加。** 集中管理側（WPSM）の「Stripe（モード・会費）」ページで、「設定に入っている会費」ではなく「いま有料会員登録すると月額・年額どちらが、いくらで適用されるか」を判定するため。従来の `plans` は月会費・年会費の欄や、置いてあるフォームのプランを並べるだけで、どれが登録に使われるかは分からなかった。
  - `signup.um`：Ultimate Member の登録フォーム（公開中・最大20件）が付ける会員区分（UM と同じ決め方：フォームの個別設定 → UM の「登録時の区分」→ WP の既定の区分）、区分を選ばせる欄（`role_select`／`role_radio`）の選択肢、フォームを置いている公開ページ。関係する会員区分ごとの「登録後の移動先」（`um_role_{ID}_meta` の `_um_auto_approve_act`・`_um_auto_approve_url`）と、移動先がこのサイトの公開ページなら そこに置いてある WP Full Pay のフォーム名・BankPay の申込ページ（`bkp_entry`）か。
  - `signup.members`：WP Full Pay Members の「会員区分 ↔ プラン」の対応（`fullstripe_options` の `wpfs_members_role_plans`）を、フォームに入っているプランの金額・通貨・周期・お試し日数・初期費用・フォーム名に置き換えたもの。**Stripe の価格IDは返さない**（どのフォームにも無い価格なら `found: false`）。
  - `signup.bankpay`：BankPay の課金サイクル（`bkp_op_billing_cycle`。未保存・不正は申込ページと同じく `monthly`）、月会費・年会費の欄の金額（カンマ区切りの複数を配列で。従来の `plans` は先頭の金額しか読めていなかった）、入会金、税率、有料会員の区分。
- いずれも公開ページに出している内容かその設定値。読み取り専用・加算的（`plans`・`pages`・`campaign` は不変）。点検モジュール 1.8.0。
- 検証：金額の欄の読み方・区分とプランの対応（価格IDが出ないこと）の検査 13 項目。実 WordPress 上で一時データ（UM の登録フォーム2件＝個別の区分／区分を選ばせる欄、登録ページ、WP Full Pay のフォームを置いた移動先、BankPay の申込ページ、課金サイクル＝年額・年会費2件）を作って読み取り、取り消し。

## 2.11.1

- **CF7 多段フォーム（Contact Form 7 Multi-Step Forms）の確認ステップへの空送信を止める。** locabofood.com で、入力ステップを経ずに確認フォームへ直接送られ、項目がすべて空の管理者宛メールが届き、メール(2)（自動返信・宛先 `[your-email]`）が「You must provide at least one recipient email address.」で失敗して Easy WP SMTP に送信エラーが残った（2026-11-24・25。UA は実在しない書式の古い Chrome＝自動送信）。
  - 原因：multistep の無料版は、前の段の値（cookie `cf7msm_posted_data`）が無くても確認ステップの送信を通す。確認フォームには入力欄が無いので、従来の入力欄ごとの検査（`wpcf7_validate_textarea` 等）が1つも走らない。前の段の値は訪問者側の cookie で運ばれるので、入力ステップを経ずに作れる。
  - `[multiform 項目名]` を含むフォーム（＝多段フォームの確認・送信ステップ）で、`wpcf7_validate`（優先度100＝multistep の順番チェックの後）に検査を追加：
    1. 引き継ぐ項目が**すべて空**なら送信を止める。画面には「ご入力内容を引き継げませんでした。お手数ですが、お問い合わせページから入力し直してください。」（REST 送信は `wpcf7_feedback_response`、JS なしの通常 POST は `wpcf7_submit` で文言を差し替え）。一部だけ空の送信は通す（multistep の「欠けていても届ける」設計を尊重）。
    2. 引き継いだ本文（設定「お問合せ本文のフィールドID」）・差出人名（差出人名チェック有効時）に、入力ステップと同じ規則（日本語必須・最小日本語文字数・URL数上限）を当てる。cookie で英語の本文を運ぶ送信も止まる。
  - フィルタ `wpsg_cf7_check_multistep_final`（既定 `true`、引数：`WPCF7_ContactForm`、引き継ぐ項目名の配列）で `false` を返せば、そのフォームは対象外。
- **宛先が空の追加メールを送らない**（`wpcf7_additional_mail`）。メール(2) などの宛先を展開して、正しいメールアドレスが1つも無ければ（追加ヘッダーの Cc/Bcc にも無ければ）そのメールを外す。届け先が無いメールは送っても失敗するだけで、送信エラーが残る。一部の項目だけ欠けた多段フォームの送信や、メール欄が任意の単段フォームにも効く。
- 入力ステップの判定を `cf7_message_violation()` / `cf7_sender_violation()` に切り出して確認ステップと共用。**入力ステップの判定内容と文言は従来どおり**（配列で送られた値は文字列にしてから判定する＝PHP 8 で `preg_match` に配列が渡って致命的エラーになるのを防ぐ）。
- いずれも「CF7スパム対策を有効化」が有効なときだけ動く。設定画面の項目追加なし。
- 検証：WP/CF7 のスタブで実ファイルを読み込む検査 23 項目。実 WordPress（CF7 6.2.6・Multi-Step Forms 4.8.1・Flamingo 2.6.4、locabofood と同じ2段フォーム、メール(2)＝宛先 `[your-email]`）をヘッドレスブラウザで操作：正常系（確認に値が出る→送信→サンクス・2通とも送信成功・Flamingo 1件）／戻る→修正→再送信／cookie `cf7msm_posted_data` を消して送信＝**引き継ぎ失敗の文言・メール0通・Flamingo 保存なし**／cookie から `your-email` だけ消す＝管理者宛だけ送信・送信エラーなし／単段フォームは従来どおり（メール欄が空なら自動返信を送らず送信エラーも残らない）／入力ページの英語だけ・4文字・URL4個は従来の文言で止まる。確認フォームの送信先への直接 POST（REST・JS なし）でも止まることを確認。**修正前（2.11.0）では同じ操作で、空の管理者宛メールの送信と「You must provide at least one recipient email address.」の失敗が再現**することを確認。WP_DEBUG で警告なし。

## 2.11.0

- **会費・キャンペーンバナーの点検 `/wpsg/v1/inspect/fees` を追加（同梱(共通)トークンで読める）。** 集中管理側（WPSM）の「会費・キャンペーン」ページで、Stripe の会費設定と会員登録ページ・特商法ページの表示が一致しているか、キャンペーンバナーを出しているかを全サイトまとめて確認するため。
  - `plans`：会費の設定（membership の dispatcher の結果から金額のあるものだけ）。返すのは 金額・通貨・月/年（interval・interval_count）・プラン名/フォーム名・入会金/初期費用・お試し日数・税率だけ。**Stripe の価格ID・会員数・鍵は返さない**（それらは個別トークン限定の `/membership`・`/stripe` のまま）。WP Full Pay は、公開中のページに `[fullstripe_form name="…"]` で置いてあるフォームかどうかを `used` で返す（古いフォームとの区別用。置き場所が見つからなければ `forms_on_pages: null`）。
  - `pages`：会員登録ページ（Ultimate Member の `core_register`、無ければ `/register/`）と特商法ページ（スラッグ `tokushoho`、またはタイトルに「特定商取引」「特商法」を含む公開ページ）のURL。
  - `campaign`：CampaignSP（`campaignsp_settings`）・CampaignQuo（`campaignquo_settings`）の 導入/有効、設定「バナーの表示」（`block`＝表示／`none`＝非表示／未保存は `null`）、プレゼント金額、ショートコードを置いている公開ページ（最大5件）。
- いずれも公開ページに出している内容かその設定値。読み取り専用・加算的（既存の点検挙動は不変）。点検モジュール 1.7.0。

## 2.10.2

- **メール送信設定の点検を個別エンドポイント `/wpsg/v1/inspect/mail` でも提供し、同梱(共通)トークンで読めるようにした。** 2.10.1 では `data.mail` が `/inspect/all`（個別トークン必須）にしか載らず、各サイトに個別トークンを設定しない限り集中管理側から読めなかった。/plugins 等と同様に同梱トークンで読める個別ルートを足し、**トークン配布なしで全サイトのメール設定を確認できる**ようにした。
- 返す内容は 2.10.1 と同じ（Easy WP SMTP / MailPoet の host/port/encryption/auth/username/from・MailPoet の `default_wp_mailer` 等）。**パスワードは `password_set` の真偽のみ**（値は返さない）。ホスト・ユーザー名・差出人は平文。
- **注意**：同梱トークンは公開リポジトリに含まれるため、この変更で各サイトの SMTP ホスト／ユーザー名／差出人が同梱トークンで読める状態になる（パスワードは露出しない）。露出を避けたいサイトは wp-config に `define('WPSG_DISABLE_DEFAULT_INSPECT_TOKEN', true);`（同梱トークン無効化＝個別トークンのみ）を設定する。
- 読み取り専用・加算的（既存の点検挙動は不変）。点検モジュール 1.6.1。

## 2.10.1

- **メール送信設定 inspector を追加**（`includes/inspectors/mail/`）。各サイトのメール送信プラグインの設定を集中管理側（WPSM）から点検できるようにする。Stripe inspector と対称の構成（抽象基底＋実装別クラス＋dispatcher＋エントリー）。
- 取得するのは次の3項目。`/wpsg/v1/inspect/all` の `data.mail` に加算（既存の点検項目は不変）。
  - **Easy WP SMTP の SMTP 設定**：option `easy_wp_smtp`（v2系）の `smtp`（host/port/encryption/auth/user）＋`mail.mailer`。本体ファイルパスが同一の旧系（option `swpsmtp_options`）にも版・名前空間クラス `\EasyWPSMTP\Core` で系統を判定して防御的に対応（`variant` を返す）。
  - **MailPoet の SMTP 設定**：独自テーブル `{prefix}mailpoet_settings` の `mta` 行（`method='SMTP'` のとき host/port/encryption/authentication/login）。
  - **MailPoet「設定＞高度な設定＞すべてのサイトのメールを送信…」がデフォルトの WordPress 送信方法か**：同テーブルの `send_transactional_emails` 行。`default_wp_mailer`（行なし/''/'0' → true、'1' → false）として明示 boolean で返す。MailPoet のニュースレター送信方式（`mta`）とは別設定として分離。
- **機微はマスク**：SMTPパスワード（Easy WP SMTP／MailPoet とも）は `password_set`（真偽）のみ。MailPoet の `mta['password']` は DB 内平文だが値は一切返さない。`mailpoet_api_key` も `has_mailpoet_api_key`（真偽）化。復号・base64デコード・mta配列の丸ごと返却は行わない。host/port/encryption/auth/username/from_* は平文可。
- **「結局いま wp_mail を誰が握っているか」の最善推定**（`summary.wp_mail_controller`＝`mailpoet`/`easy-wp-smtp`/`wp_default`）と、MailPoet の肩代わりONかつ Easy WP SMTP も設定済みの競合に `mail_wp_mail_contention` 警告を追加。対象は Easy WP SMTP / MailPoet の2種のみ（他SMTP系が担っていても「検出なし」になる旨は構造＝`baseline_mailer` で明示）。
- 読み取り専用・加算的な追加のみ（既存の点検挙動は不変）。個別ルート `/inspect/mail` は追加しない（同梱トークン漏れ回避のため `/all` 相乗りのみ＝個別トークン必須）。点検モジュール 1.6.0。
- 検証（WP不要のオフラインハーネスで実ファイルをロードし `inspect()` を完走）：両非有効／Easy WP SMTP v2設定あり／MailPoet SMTP＋肩代わりON（`default_wp_mailer=false`）／肩代わりOFF（''・行なし→`true`）／両有効の競合→`mail_wp_mail_contention`／テーブル未作成→notice で致命的エラーなし、の7ケースを確認。**全ケースで出力JSONに平文パスワード・APIキーが混入しないこと**を番兵文字列で確認。`php -l` は全新規・編集ファイルで通過。※ 実WordPress＋実プラグインでの `/inspect/all` 実機確認はリリース前に行う。

## 2.10.0

- **自己更新パッケージの署名確認を追加**（`includes/class-update-verify.php`）。このプラグインは GitHub のリリースから全サイトへ自動更新で配られるため、GitHub のアカウントやトークンが盗まれると全サイトへ悪いコードを一斉に入れられてしまう（UpdraftCentral の接続キー流出と同じ「配布元が狙われる」型）。これを防ぐ。
- 仕組み：更新を入れる直前（`upgrader_pre_download`）に、リリースに zip と並べて置いた署名ファイル（`<zip名>.sig`）を取得し、集中管理側（WPSM）の秘密鍵による Ed25519 署名を同梱の公開鍵で確かめる。確かめられなければ更新を中止し、今の版のまま動き続ける。対象はこのプラグイン自身の更新だけ（他のプラグイン・テーマ・コアには触れない）。
- 確かめること：署名ファイルがある／zip の sha256 が一致する（中身の書き換えの検出）／同梱の公開鍵で署名が正しい／署名された版が今の版より新しい（古い署名済み zip での巻き戻しの拒否）／更新情報の版と一致する。署名はダウンロード前に確かめ、偽物の zip は落とさない。
- 更新の取得元を、GitHub がその場で作る Source code の zip から、リリースに添付した配布 zip（`*-install.zip`）に変更（`enableReleaseAssets(..., REQUIRE_RELEASE_ASSETS)`）。配布 zip の無いリリースは更新として扱わない。
- 公開鍵は複数持てる（予備の鍵での入れ替え用）。wp-config の `WPSG_UPDATE_PUBKEYS` で追加でき、非常時は `WPSG_UPDATE_SKIP_VERIFY` で確認を外せる。直近の確認結果を `/wpsg/v1/inspect/core` の `update_verify` に出す（点検モジュール 1.5.0）。
- リリースは `tools/release.sh` で行う（タグの中身から配布 zip を作り、WPSM の鍵で署名・検証してから、zip と署名を同時に載せてリリースを作る）。GitHub Actions はリリースを作り直さず、署名済み zip と署名が揃っているかを点検するだけにした。
- **2.9.x → 2.10.0 の1回目だけは従来の仕組み（確認なし）で届く。2.10.0 以降の更新はすべて署名の確認を通る。**
- 検証（使い捨ての WordPress 7.1.3・実際の更新処理）：配布 zip なし→更新の提示なし／改ざん・署名なし・別の鍵・巻き戻し・版の食い違い→いずれも中止して今の版のまま有効／正常→自動更新（WP-Cron 経路）と `wp plugin update` の両方で更新され有効のまま。PHP 7.4・8.1・8.3 で同じ結果。

## 2.9.4

- **plugins inspector に WP Full Pay（WP Full Stripe）のライセンス状態読み取りを追加**。無料版 8.x にもライセンスキー入力ページ（`admin.php?page=wpfs-settings-license`）があり、開発会社側の不手際で**無効化・未入力**になっているサイトを集中管理側から洗い出すために追加した。
- 読み取り元：Themeisle SDK がオプション `{namespace}_license_data`（namespace＝プラグインのディレクトリ名の `-`→`_`）に格納する `stdClass`。無料版＝`wp_full_stripe_free_license_data`／有料版＝`wp_full_stripe_license_data`。プラグイン本体の `WPFS_License::get_data()` と同一のオプション・同一の判定（`->license === 'valid'` で有効）。
- 返す項目（`/wpsg/v1/inspect/plugins` の `wpfs_licenses[]`）：`edition`（free/premium/members）・`active`・`status`（valid / active_expired / invalid / site_inactive / not_entered 等）・`ok`・`has_key`（キーが入っているかの真偽のみ）・`expires`・`plan`（price_id）・`needs_attention`（有効なのに valid でない）。**ライセンスキー本体（`->key`）は一切返さない。**
- トップレベルに `wpfs_license_problem`（有効なエディションで valid でないものが1つでもあれば true）を追加し、スイープで要確認サイトを即座に拾えるようにした。
- 重要：このプラグインは `has_valid_key_for_fees()` により、**ライセンスが valid でないと将来の決済にプラットフォーム手数料が課される**設計。「未入力・無効化」サイトは実害につながるため洗い出す価値がある。
- 読み取り専用・加算的な追加のみ（早期 return なし・既存の点検挙動は不変）。正常系（free=valid／premium 未入力の通常構成）と異常系（未入力・site_inactive・active_expired・invalid・空オブジェクト・option=false）をスタブ環境で end-to-end 検証し、`inspect()` が完走すること・出力 JSON にキーが混入しないことを確認した。

## 2.9.3

- **緊急修正。2.9.2 の二重インストール安全装置に欠陥があり、プラグインが丸ごと無効化されていた。**
- 原因：判定に `class_exists('WPSecurityGuard')` を使っていた。PHPはファイル冒頭の（親を持たない）クラス宣言を**コンパイル時に束縛**するため、このファイル自身の `class WPSecurityGuard` が1行目を実行する前に定義済みになる。結果 `class_exists` は常に true を返し、**1つしか入っていないサイトでも必ず `return` して降りていた**。
- 症状：WPSG が読み込まれず、XML-RPC遮断・ユーザー名列挙対策・バージョン情報隠蔽・点検エンドポイント（`wpsg/v1`）がすべて無効になる。管理画面に「二重にインストールされています」の通知が出続ける。プラグイン一覧では有効に見えるため気づきにくい。
- 修正：実行時にしか定義されない定数で判定する（`defined('WPSG_MAIN_FILE')` → 直後に `define('WPSG_MAIN_FILE', __FILE__)`）。二重インストールの検出という目的は変わらない。
- 検証：正常系（1つだけ）で降りないこと、異常系（2つ目の読み込み）で致命的エラーにならず通知が1件出ること、クラスが利用可能なままであることを確認。2.9.2 の実装を同条件に置くと1つでも降りることも併せて確認した。
- **2.9.2 を導入済みのサイトは 2.9.3 へ更新が必要。** 2.9.2 のままだと無防備な状態が続く。

## 2.9.2

- **二重インストールの安全装置**を追加。既に `WPSecurityGuard` クラスが読み込まれている場合は、後から読み込まれたコピーが自身を降りる（`return`）。致命的エラーでサイトが落ちるのを防ぎ、管理者には「二重にインストールされています」の通知を出す。
- 背景：GitHub の「Source code (zip)」は中のフォルダ名が `wp-security-guard-<タグ>` になる。これを管理画面からアップロードすると、WordPress は既存の `wp-security-guard` とは**別のプラグイン**として登録する。両方を有効化すると同じクラスを二重に定義して **PHP Fatal error でサイトが落ちる**。サブドメイン87件へ手作業で導入するにあたり、この事故が起きうるため先に塞いだ。
- どちらのコピーが生き残るかはフォルダ名の読み込み順で決まるので、正しい名前の `wp-security-guard` が優先される。
- **リリース時に配布用 zip を自動添付する GitHub Actions を追加**（`.github/workflows/release-zip.yml`）。最上位フォルダを `wp-security-guard` に固定した `wp-security-guard-<タグ>-install.zip` を作り、フォルダ名を検証したうえでリリースへ添付する。**手動インストールにはこの zip を使う**。検証に失敗したらワークフローが停止するので、名前の違う zip が配られることはない。
- 自己ホスト更新（plugin-update-checker）は従来どおりソース zip を使う。`enableReleaseAssets()` は呼んでいないため、既存サイトの自動更新の経路は変わらない。

## 2.9.1

- **core inspector に「設定 → 一般」の生値を追加**（`home_option` = `get_option('home')`／`siteurl_option` = `get_option('siteurl')`）。いずれかが `http://` の場合は警告 `insecure_home_option`／`insecure_siteurl_option` を出す。
- 追加の理由：既存の `site_url` は `home_url()` の戻り値で、**`is_ssl()` によってスキームが上書きされる**。集中管理側は https で点検しているため、DBの保存値が `http://` のサイトでも `https://` として報告されていた。実際、保存値が http のまま運用されているサイトを 4 件（同一サーバー）取りこぼしていた。
- 外形からの判定には限界がある。nginx や .htaccess が WordPress に届く前に 301 で https へ転送している場合、WordPress の応答自体を観測できず保存値を推定できない（該当 23 件）。**保存値は WordPress の中でしか読めない**ため、点検項目として持つ必要がある。
- 既存の `site_url` は互換のため残す（表示URLとしては正しい）。判定には `home_option`／`siteurl_option` を使う。
- 読み取り専用の項目追加のみ。サイトの挙動・設定は一切変更しない。
- 点検モジュールのバージョンを 1.4.1 に。

## 2.9.0

- **SEO Guard（検索対策モジュール）を新設**。「屋号・法人名・代表者名だけで検索したときにシステムサイトが出てこない状態」を作るため、集中管理側（remakemanager）から各サイトの **noindex 付与・メタタグ変更**を一括で行えるようにした。各サイトを個別に開く運用を無くすのが目的。
- **書き込みの認証に Ed25519 の公開鍵署名を採用**（`WPSG_SEO_Signature`）。本プラグインは公開リポジトリで配布されており、同梱の既定トークン（`WPSG_Inspect_Token::DEFAULT_TOKEN`）はソースを読めば誰でも入手できるため、**書き込みを既定トークンには一切許さない**。集中管理側だけが秘密鍵を持ち、各サイトは公開鍵で検証する。ソースが公開されていても書き込みはできず、かつ**各サイトでの設定作業はゼロ**（自動更新で配布するだけ）。
- 署名対象に **`site_url` を含める**ため、他サイト宛の署名を使い回せない。`timestamp`（有効60秒・時計ズレ±300秒）＋`nonce`（transientで15分記録）でリプレイを拒否。ボディのSHA-256で改ざんを検知。
- **sodium が無い環境では書き込みを拒否**する（安全側）。可用性は `/seo/scan` が報告するので、展開前に対象サイトの充足を確認できる。
- 新エンドポイント（`wpsg/v1`）:
  - `GET /seo/scan` … 読み取り専用。対象4ページ（会社概要・特商法・プライバシー・利用規約）の検出と現在の noindex 状態、トップの title/description、テーマ情報、本文中の会社名・代表者名の出現箇所を返す。**DBを直接読むため外形チェックより正確**。トークン認証（既定トークン可）。
  - `GET /seo/batches` … 復元可能な適用バッチの一覧。
  - `POST /seo/apply` … 適用。**署名必須**。
  - `POST /seo/rollback` … バッチ単位で復元。**署名必須**。
- **安全装置**：`dry_run` 既定 ON（`false` の明示指定が無ければ絶対に書き込まない）／変更前の値の保存に失敗した操作は実行しない／操作は `page_noindex`・`meta_title`・`meta_desc` のホワイトリストのみ（任意のメタ更新は受け付けない）／対象は `page`・`post` のみ／1リクエスト50操作まで／監査ログを直近100件保存／`define('WPSG_DISABLE_SEO_WRITE', true)` で当該サイトの書き込みを完全遮断。
- ページ種別の判定はスラッグ＋タイトルの候補一致で行い、**判定できなかったページは返さない**（推測で確定させず、集中管理側で目視・手動割当する）。
- **フッター・著作権表記は「検出のみ」**（作業4）。修正は本文テキスト（作業3）と同じく手作業とし、自動置換は実装しない。指示書が「テンプレートファイルでの修正が効率的」としているため、修正計画がそのまま立てられるよう **6か所**を走査する：テンプレートファイル（**ファイル名＋行番号＋該当行**・子テーマと親テーマの両方・2階層まで・除外ディレクトリあり・400ファイル/300KB上限）／オプション／theme_mods／ウィジェット／**ナビメニュー項目**／サイト名(blogname)。
- ナビメニューとサイト名を対象に含めたのは実サイト調査の結果による。**テンプレートに著作権表記が無いのに `<footer>` 内へ会社名が出ているケース**（onlinesalon 系テーマ＝対象16件中11件）があり、フッターメニューの項目名やサイト名が発生源になりうるため。
- フッター該当は **会社名・代表者名を含む行を `high`、著作権表記だけの行を `low`** に分類し、high を先頭へ並べ替える（開発会社名の定型表記などノイズに埋もれないようにするため）。`high_hits` と `total_hits` を併記。
- SEOプラグイン非導入サイト向けに、WPSG 独自の noindex 一覧（option `wpsg_seo_noindex_ids`）と `wp_robots` フィルタを用意。メタタグ書き換えは現時点で **Yoast SEO のみ対応**（対象69件中67件がYoast）。
- 点検モジュールのバージョンを 1.4.0 に。

## 2.8.0

- **Flamingo データ一括削除機能を新設**（`WPSG_Flamingo_Cleanup`／「セキュリティガード → Flamingo削除」）。Flamingo が蓄積した**受信メッセージ(flamingo_inbound)**と**アドレス帳(flamingo_contact)**を、日付条件で**完全削除**（`wp_delete_post($id, true)`＝ゴミ箱を経由しない）。スパム流入の入口対策ではなく、蓄積データの掃除用。
- **対象は個別選択**（受信メッセージ／アドレス帳のチェックボックス・既定は両方）。**全ステータス対象**（trash/spam 含む）＝post_status を非フィルタで抽出するため取りこぼしなし。
- **期間指定**：全期間／指定日以前（日付ピッカー）／N日より古い（日数）。判定は `post_date`。
- **Ajaxバッチ処理**（250件/回・JSループ）：進捗表示（処理済み／残件）、**中断ボタン**、中断・失敗しても**再実行で続きから**（各バッチが現在の一致IDを再取得するためレジューム可能）。実行前に**削除予定件数をプレビュー**。
- **安全策**：`manage_options` 権限＋nonce、実行前の**確認ダイアログ**（件数明示・取り消し不可を表示）、**実行ログ**を option `wpsg_flamingo_log` に直近20件保存（実行日時・実行者・条件・削除件数）。
- ⚠️ **アドレス帳の日付は「連絡先の作成日」基準**（最終問い合わせ日ではない）。古くから登録され最近も問い合わせている連絡先も、作成日が条件に合えば削除される旨を画面に明示。最終受信日基準が必要になれば inbound からの逆引きで拡張可能。

## 2.7.0

- **Stripe点検の「モード概要」を既定/共通トークンでも取得可能に**（`/wpsg/v1/inspect/stripe`）。集中管理側が **wp-config への `WPSG_INSPECT_TOKEN` 追加や個別トークン発行なし**で、全サイトの **テスト/本番モード（test/live）** を収集できるようにした（プラグイン自動更新で全サイトへ配布＝サイト個別作業ゼロ）。
- **機微詳細は従来どおり個別(explicit)トークン限定**：既定/共通トークンでの `/stripe` は `redact_stripe_to_mode()` で **モード概要（test/live/configured の件数・実装名・モード一貫性）だけ**に絞り、**鍵の設定有無・webhook・通貨・実装詳細は返さない**。個別トークンで叩けば従来どおり全項目。
- ゲート変更：既定トークンの機微ブロック対象を `/membership` `/all` のみに（`/stripe` は上記redactで安全に開放）。`route_stripe` はリクエストのトークン分類（`token_class()`）に応じて全項目/概要を出し分け。
- 目的：本番リリースしたのに Stripe がテストモードのまま、を集中管理側で継続監視できるようにする（決済実装＝WP Full Pay / WooCommerce の両方に対応）。

## 2.6.0

- **会員登録スパム対策モジュール（セクション6）を新設**。WordPress標準（`wp-login.php?action=register`）と **WooCommerce のマイアカウント登録フォーム**の両方に適用。ECMサイトで発生した「登録メール中継目的のスパム会員登録（約950通が外部配送）」への恒久対策。
- **JSトークン検証**（最重要）：フォームにJSで書き込むワンタイムトークンを検証し、JavaScriptを実行しないスクリプト型POSTボットをほぼ完全に遮断。当日/前日分を許可しUTC日付境界に対応。
- **多層防御**：ハニーポット（画面外の隠し欄）／**署名付き時間トラップ**（表示から最小秒数未満を拒否・キャッシュ誤検知回避のため下限のみ）／**ユーザー名の内容検証**（URL・不正TLDドメイン・スパム定型句・40字超を拒否）／**IP単位のレート制限**（トランジェント・IPはハッシュ化し平文非保存）。
- **`wp-login.php?action=register` の遮断**：`login_init` でGET/POST双方をトップへリダイレクト。**`users_can_register` の値に依存せず**遮断するため、WordPress標準設定を「登録可」に戻しても防御が維持される。
- **メール抑制オプション**（既定OFF）：登録者宛「ログインの詳細」メール／管理者宛「新規ユーザー登録」通知を停止可能（登録者宛は正規顧客がパスワード設定メールを受け取れなくなる副作用を管理画面に明記）。
- **拡張フィルタ**：`wpsg_registration_spam_keywords`（キーワード上書き）／`wpsg_registration_looks_like_spam`（判定上書き）／`wpsg_client_ip`（Cloudflare等でのIP差し替え）／`wpsg_registration_pre_validate`（外部CAPTCHA差し込み口）。
- マスタースイッチ `enable_registration_guard`（既定ON）で全体を一括ON/OFF。管理画面でマスターOFF時は残り8項目をJSで非活性化。全9キーを `sanitize_options()` に登録（保存漏れなし）。
- ※ セクション番号：点検モジュールの旧「6/7」は別描画（`wpsg_admin_page_extension_render`）かつ v2.5.2 で既定非表示のため、設定フォーム上の番号衝突なし。

## 2.5.3

- **プラグイン一覧にシステム略語ラベルを表示**（`WPSG_Plugin_Labeler`）。管理画面「プラグイン」でプラグイン名の後ろに `【MS・OS】` 等を薄字で表示し、どのシステム用かを可視化（名称変更は不要）。
- 判定は **`System:` プラグインヘッダー優先 → 同梱の slug→システム略語マップ**でフォールバック。third-party/インフラは対象外。
- 略語は remakemanager / GitHub と統一（MS/OS/LC/ECM/CRMS/LCF）。フォルダ名の版/old/main 揺れは正規化して照合。
- マップは `wpsg_plugin_system_map` フィルタで拡張・上書き可能。

## 2.5.2

- **管理画面の「6. サイト点検設定」「7. サイト機能フラグ管理」を既定で非表示**に変更。点検・プラグイン版取得は集中管理側（remakemanager）で行うため、各サイトの管理UIは不要。
- **REST 点検エンドポイントは維持**（`/wpsg/v1/inspect/*`）。同梱の既定トークンでの点検は従来どおり動作するため、集中管理側の診断に影響なし。
- トークン発行/許可IP設定/機能フラグ保存の各UI・保存処理は読み込まない（`WPSG_Admin_Page_Extension` を初期化しない）。
- 再表示が必要になった場合は `add_filter('wpsg_enable_inspector_admin_ui', '__return_true');` の1行で復帰可能（機能自体は残置）。

## 2.5.1

- **同梱の既定Inspectorトークン**を追加（複数サイト一括運用向け）。サイト側で個別トークン（`WPSG_INSPECT_TOKEN` 定数 or 管理画面発行）を一切設定していなくても、集中管理側から診断できる。→ **各サイトを開いてトークンを設定する初回作業が不要**（v2.5.0 の自動更新で配布するだけ）。
- **既定トークンは低リスク項目のみ許可**：`core` / `theme` / `plugins` / `features` / `health`。`membership` / `stripe` / `all`（機微情報）は従来どおり**個別トークン必須**（`token_scope` 403）。
- 高機微サイトで既定トークンを無効化するには wp-config で `define('WPSG_DISABLE_DEFAULT_INSPECT_TOKEN', true);`（個別トークンのみ有効化）。
- トークン検証を `verify()` から `classify()`（`explicit` / `default` / `false`）へ整理。REST 層が分類に応じてエンドポイントを絞る。
- 注意：この既定トークンは配布物に含まれるため公開情報です。露出するのはテーマ/プラグイン等の**バージョン・構成メタのみ**（機微APIは対象外）。IP許可リストの併用と、必要なら個別トークン運用を推奨。

## 2.5.0

- 自己ホスト更新（plugin-update-checker v5.7 同梱・GitHub更新元）。既定でこのプラグインの自動更新をON（`WPSG_DISABLE_AUTO_UPDATE` で無効化可）。更新元は `WPSG_UPDATE_REPO` / 認証 `WPSG_UPDATE_TOKEN` / ブランチ `WPSG_UPDATE_BRANCH` で上書き可。
- Inspectorトークンの共通トークン対応：`define('WPSG_INSPECT_TOKEN', '…')`（wp-config）で全サイト共通トークンを受け付け（`verify()`／`is_set()`）。サイトごとのトークン発行なしで一括運用が可能に。IP許可リストと併用推奨。

形式は [Keep a Changelog](https://keepachangelog.com/ja/1.1.0/) に準拠し、
バージョニングは [Semantic Versioning](https://semver.org/lang/ja/) に従います。

---

## [2.4.3] - 2026-05-01

### トークン平文表示問題の真の修正 (緊急)

#### Fixed(修正)
- **「新規トークン生成」「トークンを再生成」を実行しても、平文トークンが画面上に表示されない問題を真の解決**
  - 症状: トークン生成は成功し、生成された平文トークンの DOM 要素も存在するが、画面上に**サイズゼロ (`display: none`) で表示されない**
  - 真の原因: `<div class="notice notice-info">` クラスを使っていたため、**WordPress 標準の admin notice 管理機構や、他プラグインの notice 操作スクリプト**が「これは admin notice」として認識し、移動・hide 等の処理を施していた
  - 修正: ビューファイル内の **すべての `notice notice-*` クラスを独自クラス (`wpsg-status-box`, `wpsg-flash-token-box`)** に置き換え、インラインスタイルで同等の見た目を再現
  - これにより、**80サイト展開時に各サイトのプラグイン環境に依存しない**安定動作を保証

#### Changed(変更)
- ビューファイル `inspector-settings.php`:
  - `notice notice-success is-dismissible` → `wpsg-status-box wpsg-status-success`
  - `notice notice-warning is-dismissible` → `wpsg-status-box wpsg-status-warning`
  - `notice notice-info` → `wpsg-flash-token-box`
- ビューファイル `features-editor.php`:
  - `notice notice-success is-dismissible` → `wpsg-status-box wpsg-status-success`
  - `notice notice-info is-dismissible` → `wpsg-status-box wpsg-status-info`
  - `notice notice-warning` → `wpsg-status-box wpsg-status-warning`
- 拡張クラス `class-admin-page-extension.php`:
  - フォールバック警告 `notice notice-warning` → `wpsg-status-box wpsg-status-warning`
- スタイルはすべて**インラインで明示**(他プラグインの CSS 干渉を避けるため)
  - 成功通知: 緑系 (`#f0f9f0` / `#00a32a`)
  - 警告通知: 黄系 (`#fff8e5` / `#dba617`)
  - 情報通知: 青系 (`#e8f4fd` / `#2271b1`)
  - 平文トークン表示: 強調黄色 (`#fef3c7` / `#f59e0b` 太枠)
- バージョンを 2.4.2 → 2.4.3

#### Note(80サイト展開への影響)
- 各サイトには様々なプラグインがインストールされており、それぞれが管理画面の `.notice` 要素を独自に操作している可能性がある
- 本修正により、どんなプラグイン環境でも一貫したトークン表示が保証される
- ただし `is-dismissible` (右上のXボタン) は使えなくなった (admin notice 専用機能のため)
  - 通知は次のページ遷移で消えるので、運用上の問題はない

#### 既存トークンへの影響
- なし。トークン値そのものは変更されない
- ただし、v2.4.2 以前で「平文を保存できなかった」トークンは取り戻せないので、再生成が必要

---

## [2.4.2] - 2026-05-01

### トークン平文表示問題の修正 (緊急)

#### Fixed(修正)
- **「新規トークン生成」「トークンを再生成」を実行した直後に、平文トークンが画面に表示されない問題を修正**
  - 症状: トークン生成は成功し「✓ 設定済み」になるが、生成画面で64文字の平文トークンが表示されない
  - 原因: `set_transient` → `wp_redirect` → `get_transient` の流れで、オブジェクトキャッシュ (Redis/Memcached) 環境では transient が消失するケースがあった
  - 修正: `set_transient`/`get_transient` から `update_user_meta`/`get_user_meta` への切り替え。User Meta は `wp_usermeta` テーブルへの直接書き込みなので、キャッシュ整合性問題の影響を受けにくい

#### Changed(変更)
- 平文トークンの保持期間を 60秒 → 300秒 に延長
  - User Meta は明示削除しない限り永続するため、表示忘れ防止のため期限切れチェックを追加
  - 取得時に期限を確認し、期限切れなら表示せず削除のみ
- バージョンを 2.4.1 → 2.4.2

#### Added(追加)
- ヘルパーメソッド `WPSG_Admin_Page_Extension::consume_flash_token($user_id)`
  - User Meta から平文トークンを取り出して即削除する処理を集約
  - 取得後の自動削除により「1度だけ表示」保証を維持
- v2.4.1以前との後方互換コード
  - 旧 transient ベースの値が残っている場合は、それも消費して優先表示

#### Note(運用への影響)
- **既存のトークンは引き続き有効です** (本修正はトークン値そのものでなく、平文の一時表示方法のみ変更)
- v2.4.1 環境ですでに `✓ 設定済み` だが平文を保存できなかった場合は、もう一度「トークンを再生成」してください

#### 影響を受けるファイル
- `wp-security-guard.php` (バージョン)
- `README.md` (バージョン)
- `CHANGELOG.md` (本エントリ)
- `includes/admin/class-admin-page-extension.php` (transient → user_meta 切り替え + ヘルパー追加)

---

## [2.4.1] - 2026-05-01

### 管理画面レイアウト崩れ修正 (恒久対応)

#### Fixed(修正)
- **管理画面の「6. サイト点検設定」「7. サイト機能フラグ管理」セクションが左サイドバー(160px)の後ろに潜り込むレイアウト崩れを恒久修正**
  - 原因: `admin_footer-{hookname}` フックで `<div class="wrap">` を出力していたため、セクションが `#wpcontent` の外側 (`#wpwrap` 直下) に配置されていた
  - 修正: メインプラグインの `render_admin_page()` 内で `do_action('wpsg_admin_page_extension_render')` を発火し、`<div class="wrap">` の内部で点検セクションを描画するように変更
  - 影響範囲: `wp-security-guard.php` (メインプラグイン), `class-admin-page-extension.php` (拡張クラス), `inspector-settings.php` / `features-editor.php` (ビューファイル)

#### Added(追加)
- 拡張フック `wpsg_admin_page_extension_render`
  - メインプラグインの設定画面 (`<div class="wrap">...</div>`) 内部・閉じ `</div>` 直前で発火
  - 点検モジュール (Phase 1〜4) はこのフックでセクションを描画する
  - サードパーティプラグインや独自カスタマイズもこのフックを利用可能
- 後方互換フォールバック (`render_legacy_fallback()`)
  - 古いメインプラグイン (v2.4.0以前) と新しい点検モジュールが組み合わされた場合のため
  - `admin_footer` フックで描画した内容をJavaScriptで `#wpcontent > .wrap` 内部に移動
  - フォールバック動作時は管理画面に warning 通知を表示

#### Changed(変更)
- ビューファイル (`inspector-settings.php`, `features-editor.php`) の冒頭の `<div class="wrap">` を `<div class="wpsg-inspector-section">` / `<div class="wpsg-features-section">` に変更
  - 親に `<div class="wrap">` がある前提の構造に整理
  - WordPress標準のwrap CSSが二重適用されないように
- バージョンを 2.4.0 → 2.4.1

#### Note(影響なし)
- REST API (`/wp-json/wpsg/v1/inspect/*`) のレスポンス構造は完全互換
- 点検モジュールのバージョン (`WPSG_INSPECTOR_VERSION`) は 1.3.0 のまま据え置き
- Pythonランナー側に変更なし
- データベース構造に変更なし

#### Verification(動作確認方法)
1. v2.4.1 を有効化後、管理画面 → セキュリティガード を開く
2. 下にスクロールして「6. サイト点検設定」の表が左サイドバーの後ろに隠れていないことを確認
3. 「7. サイト機能フラグ管理」のフォーム要素が画面中央に正しく表示されていることを確認

---

## [2.4.0] - 2026-04-30

### Stripe決済inspector追加(Phase 4)

#### Added(追加)
- Stripe決済設定inspector (`includes/inspectors/stripe/`)
  - 抽象基底クラス `WPSG_Stripe_Inspector_Base`
    - 機微情報マスクヘルパー (`key_prefix()` で先頭8文字のみ返却)
    - 共通レスポンス構造のテンプレート (`build_response()`)
    - 命名ゆらぎ吸収用 `find_value()`
  - 個別inspector
    - `WPSG_Stripe_WC_Gateway` - WooCommerce公式Stripe Gateway
    - `WPSG_Stripe_WC_Vendors_Connect` - WC Vendors Stripe Connect
    - `WPSG_Stripe_WP_Full_Stripe` - Themeisle版WP Full Stripe (オプション名は8候補から探索)
    - `WPSG_Stripe_PayPal_Plugins` - 公式WC PayPal Payments / Payment Plugins for PayPal
    - `WPSG_Stripe_BankPay` - 振込先口座設定の有無のみ確認
  - ディスパッチャー `WPSG_Stripe_Dispatcher`
    - 複数決済実装の同居対応
    - **モード一貫性チェック**(WC StripeはLive、WP Full StripeはTest 等の不一致を検出)
- REST APIエンドポイント追加
  - `/wp-json/wpsg/v1/inspect/stripe` - 決済設定の統合結果
  - `/wp-json/wpsg/v1/inspect/all` を決済設定込みに拡張
- 管理画面のエンドポイント一覧に `/stripe` 追加

#### 機微情報マスク方針(厳格)
- Publishable Key: 先頭8文字のみ (例: `pk_live_xxxxxxxx`)
- Secret Key: 「設定済み/未設定」のboolのみ
- Webhook Secret: 「設定済み/未設定」のboolのみ
- Connect Application ID: 先頭8文字のみ
- BankPay 振込先口座: 設定有無のboolのみ(中身は絶対に返さない)

#### Changed(変更)
- バージョンを 2.3.0 → 2.4.0
- 点検モジュールのバージョンを 1.2.0 → 1.3.0

#### Note(WP Full Stripeのオプション名)
WP Full Stripe (Themeisle版) のStripe鍵保存先オプション名は実機未確認。
8候補のオプション名を順に試行し、見つかったものを `custom.option_name_used` で返す。
WP-CLIで以下のコマンドにより実際のキー名を確認可能:

```bash
wp option list --search="*Stripe*" --format=table
wp option list --search="*fullstripe*" --format=table
wp option list --search="*wpfs*" --format=table
```

#### 既存機能への影響
- なし。Phase 1/2/3 のAPIは変更なし(`/inspect/all` には `stripe` キーが追加されるが互換性保持)

---

## [2.3.0] - 2026-04-30

### 会員管理プラグイン別inspector追加(Phase 3)

#### Added(追加)
- 会員管理プラグイン別inspector (`includes/inspectors/membership/`)
  - 抽象基底クラス `WPSG_Membership_Inspector_Base`
    - 共通インターフェース: `is_active()` / `get_implementation_id()` / `get_products()` / `get_metadata()`
  - 個別inspector
    - `WPSG_Membership_Ultimate_Member` - UMロール情報、UM管理ロール検出、アドオン検出
    - `WPSG_Membership_WP_Full_Stripe` - Themeisle版WP Full Stripeのフォーム/プラン (テーブル直接参照)
      - 6種類のフォームテーブル (subscription/payment/donation × inline/checkout) を横断スキャン
      - decoratedPlans JSON展開
      - 旧版Mammothology製プラグインの残存検出
      - members テーブルのlivemode混在検出
    - `WPSG_Membership_WooCommerce` - WC商品、決済ゲートウェイ、サブスクリプション検出
    - `WPSG_Membership_WC_Vendors` - コミッション率、ベンダー数、Pro/Stripe Connectアドオン検出
    - `WPSG_Membership_WP_Crowdfunding` - プロジェクト・リワード情報
    - `WPSG_Membership_BankPay` - 月額/年額/入会金プラン、会員ステータス統計
      - 振込先口座は機微情報のため設定有無のみ返却
  - ディスパッチャー `WPSG_Membership_Dispatcher`
    - 複数実装の同居対応 (UM + WP Full Stripe + BankPay 等)
    - 拡張用フィルターフック `wpsg_inspect_membership_inspectors`
- REST API エンドポイント追加
  - `/wp-json/wpsg/v1/inspect/membership` - 全会員管理inspectorの統合結果
  - `/wp-json/wpsg/v1/inspect/all` を会員管理込みに拡張
- 管理画面のエンドポイント一覧に `/membership` 追加

#### Changed(変更)
- バージョンを 2.2.0 → 2.3.0
- 点検モジュールのバージョンを 1.1.0 → 1.2.0

#### 設計上のポイント
- 「products」概念で全実装を統一表現 (フォーム/プラン/商品/プロジェクト/ロール)
- WP Full Stripeのプラン情報はREST API非公開のため `$wpdb` 直接参照
- 旧版Mammothology製プラグイン残存を inspectors/plugins と membership/wp-full-stripe の両方で検出
- BankPayは点検プラグイン側に直接実装 (フィルターフック方式から変更、v1.1の仕様書に従う)

#### 既存機能への影響
- なし。Phase 1/2 のAPIは変更なし(`/inspect/all` には新フィールドが追加されるが互換性保持)

---

## [2.2.0] - 2026-04-30

### 機能フラグ管理モジュール追加(Phase 2)

#### Added(追加)
- 機能フラグ管理モジュール
  - 26機能 × 7カテゴリ × 6システム種別の定義マスター (`class-feature-registry.php`)
  - 自動検出器 (`class-feature-detector.php`)
    - プラグインの存在、関数、テーブル、オプション値から各機能を判定
    - 信頼度を high / medium / low / none で返却
    - 拡張用フィルター `wpsg_inspect_detect_feature_{feature_id}` 提供
  - 確定値の保存・取得 (`class-feature-storage.php`)
    - サイト種別、サイトラベル、機能フラグ、備考を `wp_options.wpsg_site_features` に保存
    - 保存値と検出値の乖離計算
- REST API エンドポイント追加
  - `/wp-json/wpsg/v1/inspect/features` - 保存値・検出値・乖離・サマリーを返却
  - `/wp-json/wpsg/v1/inspect/all` を機能フラグ込みに拡張
- 管理画面に「7. サイト機能フラグ管理」セクションを追加
  - システム種別の選択
  - サイトラベルの設定
  - カテゴリ別の機能フラグ編集 (チェックボックス)
  - 各機能の検出結果と信頼度の可視化
  - 「自動検出してプリセット」ボタン
  - 乖離行のハイライト表示
  - 備考メモ

#### Changed(変更)
- バージョンを 2.1.0 → 2.2.0 (機能追加のため)
- 点検モジュールのバージョンを 1.0.0 → 1.1.0
- `/inspect/all` レスポンスに `features` セクション追加 (互換性破壊なし)

#### 既存機能への影響
- なし。Phase 1 の API は変更なし。

---

## [2.1.0] - 2026-04-30

### サイト点検モジュール追加(Phase 1)

#### Added(追加)
- サイト点検モジュール (`includes/` 配下)
  - REST API エンドポイント `/wp-json/wpsg/v1/inspect/*`
    - `/health` - 認証不要の軽量稼働確認
    - `/all` - 全項目一括取得 (認証必要)
    - `/core` - WordPress / PHP / MySQL 情報 (認証必要)
    - `/theme` - 有効テーマ・親テーマ・更新有無 (認証必要)
    - `/plugins` - 全プラグイン一覧 + 旧版残存検出 (認証必要)
  - Bearer トークン認証 (ハッシュ化保存)
  - レート制限 (1分60リクエスト/IP)
  - 許可IP制限 (任意設定)
  - アクセスログ (最終アクセス日時・IP)
- 管理画面に「6. サイト点検設定」セクションを追加
  - トークン生成・再生成・削除
  - 許可IPリスト管理
  - エンドポイント一覧表示
  - curl 動作確認コマンド表示

#### Changed(変更)
- バージョンを 2.0.0 → 2.1.0 (機能追加のため マイナーバージョンアップ)

#### 既存機能への影響
- なし。既存のセキュリティ機能 (XML-RPC遮断・ユーザー名列挙対策等) は変更なし。
- 点検モジュールは独立したクラスとして読み込まれ、既存の `WPSecurityGuard` クラスには一切手を加えていない。

---

## [2.0.0] - 2026-04-25

### 統合・刷新版リリース

#### Added(追加)
- ユーザー名列挙対策機能
  - REST APIユーザー情報保護(`/wp-json/wp/v2/users`)
  - `?author=N` リクエスト遮断
  - ログインエラーメッセージ統一
- WordPressバージョン情報隠蔽機能
  - `<meta name="generator">` の削除
  - RSSフィードのgeneratorタグ除去
  - CSS/JSの `?ver=X.X.X` クエリ削除
- アプリケーションパスワード無効化機能
- CF7スパム対策の強化
  - 最小日本語文字数チェック
  - URL数上限チェック

#### Changed(変更)
- 管理画面を「セキュリティガード」メニューに統一
- 各機能を個別にON/OFF可能なUIに再構成
- XML-RPC遮断を `.htaccess` からプラグイン側に移行(Apache/Nginx問わず動作)

#### Integrated(統合)
- 旧プラグイン `spam-guard-cf7` の全機能を統合
  - 設定値・動作は完全継承(`message_field`, `check_sender`, `sender_field`)
  - エラーメッセージ「英語でのお問い合わせには対応しておりません」を踏襲

---

## [1.0.0] - 2026-04-25

### 初版リリース(中間版)

#### Added
- `.htaccess` のXML-RPC遮断記述をプラグイン側に統合
- 旧 `spam-guard-cf7` プラグインを統合(日本語チェック機能)
- 基本的な管理画面

---

## 旧 spam-guard-cf7 プラグイン(本プラグインの前身)

### 機能
- Contact Form 7 の本文フィールドに日本語(ひらがな/カタカナ/漢字)が含まれない投稿をブロック
- 差出人名フィールドのチェック機能(オプション)
- フィールドIDのカスタマイズ機能
