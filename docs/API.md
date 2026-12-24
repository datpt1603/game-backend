# Game Tele API

REST API cho Telegram Mini App. Base URL production có dạng `https://<domain>/api`; tất cả API request/response dùng JSON và thời gian trả về theo ISO 8601.

## Chọn game và xác thực Telegram

Tất cả endpoint game, trừ callback AdsGram và Monetag, yêu cầu:

```http
Accept: application/json
X-Game-Slug: coffee
```

Giá trị `X-Game-Slug` là slug game đã seed, ví dụ `coffee` hoặc `chicken`. Game phải đang hoạt động.

Endpoint cần xác thực Telegram còn yêu cầu:

```http
X-TG-Platform: android
X-Telegram-Init-Data: <Telegram.WebApp.initData>
```

Các giá trị platform được chấp nhận: `android`, `ios`, `android_x`. Nếu `TELEGRAM_MOBILE_ONLY=false`, bước kiểm tra platform được bỏ qua; chữ ký Telegram vẫn bắt buộc. Client phải gửi nguyên chuỗi `Telegram.WebApp.initData`, không gửi `initDataUnsafe` và không tự tạo lại chữ ký. Backend kiểm tra HMAC SHA-256 bằng bot token của game và từ chối dữ liệu quá hạn theo `TELEGRAM_INIT_DATA_TTL` (mặc định 3600 giây).

Các header CORS được cấu hình: `Content-Type`, `Accept`, `Authorization`, `X-Telegram-Init-Data`, `X-TG-Platform`, `X-Game-Slug`.

Ví dụ đăng nhập:

```bash
curl -X POST 'https://<domain>/api/auth/me' \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -H 'X-Game-Slug: coffee' \
  -H 'X-TG-Platform: android' \
  -H 'X-Telegram-Init-Data: <Telegram.WebApp.initData>' \
  -d '{}'
```

## Endpoint công khai

### `GET /game-config`

Chỉ cần `X-Game-Slug`. Không trả về `bot_token`, `adsgram_secret` hoặc `monetag_secret`.
Thông tin công khai có thêm `monetag_zone_id` và `monetag_enabled`.

Response:

```json
{
  "game": {
    "id": 1,
    "slug": "coffee",
    "name": "Vườn Cà Phê",
    "bot_username": "coffee_bot",
    "adsgram_reward_block_id": "reward-block",
    "adsgram_speedup_block_id": "speedup-block",
    "main_currency_name": "Hạt cà phê",
    "sub_currency_name": "Phân bón",
    "main_currency_icon": null,
    "sub_currency_icon": null,
    "building_name": "Vườn cà phê",
    "main_per_vnd": 11000,
    "main_per_sub": 125,
    "ad_reward_amount": 300000,
    "ad_cooldown_minutes": 20,
    "ad_daily_limit": 10,
    "ad_reduce_minutes": 30,
    "min_withdraw_vnd": 5000,
    "theme_config": {
      "primary": "#6F4E37",
      "accent": "#C8A96A",
      "icon": "coffee"
    },
    "required_channels": []
  }
}
```

## Endpoint người chơi

Các endpoint trong phần này yêu cầu đủ ba header xác thực Telegram nêu trên.

| Method | Path | Giới hạn | Mô tả |
|---|---|---:|---|
| `POST` | `/auth/me` | 20/phút | Tạo hoặc đồng bộ người chơi; gán người giới thiệu từ `start_param=ref_<telegram_id>` khi hợp lệ. |
| `POST` | `/auth/check-channels` | 15/phút | Kiểm tra trạng thái tham gia các kênh game. |
| `POST` | `/farm/harvest` | 5/phút | Thu hoạch ca đã hoàn tất. |
| `POST` | `/farm/upgrade` | 10/phút | Nâng cấp trang trại bằng số dư phụ. |
| `POST` | `/shop/exchange` | 10/phút | Đổi tiền chính sang tiền phụ. |
| `POST` | `/shop/giftcode` | 10/phút | Đổi giftcode; mỗi người chơi chỉ dùng một lần cho mỗi mã. |
| `GET` | `/referrals` | 20/phút | Danh sách người chơi được giới thiệu, phân trang 20 mục. |
| `GET` | `/withdrawals` | 20/phút | Lịch sử yêu cầu rút tiền của người chơi, phân trang 20 mục. |
| `POST` | `/withdrawals` | 3/60 phút | Tạo yêu cầu rút tiền; yêu cầu xác thực Turnstile. |

### `POST /auth/me`

Body rỗng. Trả `game`, `user` và cấu hình cấp độ hiện tại:

```json
{
  "game": {
    "id": 1,
    "slug": "coffee",
    "name": "Vườn Cà Phê"
  },
  "user": {
    "id": 42,
    "telegram_id": 123456789,
    "username": "player",
    "first_name": "An",
    "referred_by": null,
    "farm_level": 1,
    "main_balance": 0,
    "sub_balance": 0,
    "harvest_ready_at": "<ISO-8601 datetime>",
    "ad_views_today": 0,
    "last_ad_at": null
  },
  "level_config": {
    "level": 1,
    "yield_per_shift": 100000,
    "shift_minutes": 240,
    "upgrade_sub_cost": 500
  }
}
```

### `POST /auth/check-channels`

Body rỗng. `restricted` được tính là đã tham gia nếu Telegram trả `is_member=true`.

```json
{
  "all_joined": false,
  "channels": [
    {
      "title": "Cộng đồng",
      "chat_id": "@coffee",
      "url": "https://t.me/coffee",
      "joined": false
    }
  ]
}
```

### Nông trại và cửa hàng

`POST /farm/harvest` và `POST /farm/upgrade` nhận body rỗng. Khi thành công, response gồm `message` và `user` với số dư, cấp độ và thời gian thu hoạch mới.

`POST /shop/exchange`:

```json
{
  "sub_amount": 10
}
```

`sub_amount` phải là số nguyên dương. Số tiền chính bị trừ bằng `sub_amount * main_per_sub`.

`POST /shop/giftcode`:

```json
{
  "code": "WELCOME"
}
```

Mã phải còn hạn và chưa vượt số lượt sử dụng. Thành công trả `message` và `user` đã cập nhật.

### Rút tiền

`POST /withdrawals`:

```json
{
  "vnd_amount": 5000,
  "bank_code": "VCB",
  "account_number": "0123456789",
  "account_name": "NGUYEN VAN A",
  "turnstile_token": "<Cloudflare Turnstile response token>"
}
```

`vnd_amount` phải ít nhất `min_withdraw_vnd` và là bội số của 5.000. Hệ thống quy đổi `main_amount = vnd_amount * main_per_vnd`, trừ số dư ngay khi tạo lệnh và trả HTTP `201` với `withdrawal` có trạng thái `pending`. Nếu bị từ chối, số tiền đã trừ được hoàn lại.

Frontend gửi token Turnstile vào `turnstile_token`; backend xác minh token với Cloudflare Siteverify bằng `TURNSTILE_SECRET_KEY`. Không gửi secret key xuống client.

## Quản trị rút tiền

Dashboard web dùng tài khoản quản trị riêng và token Sanctum hết hạn sau 12 giờ. Admin thường bị giới hạn theo game qua bảng `admin_game`; master có quyền trên tất cả game hiện tại và game tạo sau này. Tạo admin theo game bằng `php artisan admin:create <email> <game-slug...>`, hoặc tạo master bằng `php artisan admin:create <email> --master`. Cả hai lệnh đều hỏi mật khẩu và không yêu cầu tài khoản Telegram. Có thể cấp hoặc thu hồi master cho tài khoản hiện tại bằng `php artisan admin:master <email>` hoặc `php artisan admin:master <email> --revoke`.

| Method | Path | Mô tả |
|---|---|---|
| `POST` | `/admin/auth/login` | Đăng nhập bằng `email` và `password`, trả token Sanctum. |
| `GET` | `/admin/auth/me` | Thông tin tài khoản và danh sách game được cấp quyền. |
| `DELETE` | `/admin/auth/logout` | Thu hồi token hiện tại. |
| `GET` | `/admin/dashboard` | Thống kê tổng quan và các lệnh rút tiền mới nhất. |
| `GET` | `/admin/games` | Cấu hình các game được cấp quyền; chỉ trả cờ secret đã cấu hình, không trả secret. |
| `POST` | `/admin/games` | Tạo game mới; chỉ admin master được phép. Secret chỉ nhận vào, không trả ra. |
| `PATCH` | `/admin/games/{slug}` | Cập nhật cấu hình game; bỏ qua secret không gửi hoặc để trống. |
| `GET` | `/admin/users` | Danh sách, tìm kiếm và phân trang người chơi. |
| `GET` | `/admin/users/{id}` | Hồ sơ và lịch sử hoạt động cơ bản. |
| `GET` | `/admin/logs` | Lịch sử nhiệm vụ và callback AdsGram. |

| Method | Path | Mô tả |
|---|---|---|
| `GET` | `/admin/withdrawals` | Danh sách, lọc tùy chọn theo `status` và `game_slug`; mỗi mục có `risk_flags`. |
| `POST` | `/admin/withdrawals/{id}/process` | Đánh dấu lệnh `paid` hoặc `rejected`. |

Dashboard gửi token bằng `Authorization: Bearer <token>` và game đang chọn bằng header `X-Game-Slug`; dùng `all` để tổng hợp các game được cấp quyền. Các endpoint rút tiền hiện có vẫn hỗ trợ xác thực Telegram và `users.is_admin=true` để tương thích Mini App.

Ví dụ lọc:

```text
GET /api/admin/withdrawals?status=pending&game_slug=coffee
```

`risk_flags` gồm `duplicate_account_users`, `duplicate_ip_users` và `is_suspicious`; số lượng là số người chơi khác có tài khoản ngân hàng hoặc IP yêu cầu trùng trong cùng game.

`POST /admin/withdrawals/{id}/process`:

```json
{
  "action": "rejected",
  "note": "Thông tin tài khoản không hợp lệ"
}
```

`action` chỉ nhận `paid` hoặc `rejected`. Lệnh không còn `pending` không thể xử lý lại.

## Callback AdsGram (server-to-server)

### `GET /ads/{slug}/reward-callback`

Game được xác định bằng `{slug}` trên URL; endpoint này không dùng header Telegram. Cấu hình callback URL trên AdsGram và truyền các query parameters:

```text
https://<domain>/api/ads/coffee/reward-callback?telegram_id=<TG_ID>&type=main&event_id=<UNIQUE_EVENT_ID>&secret=<ADS_COFFEE_SECRET>
```

Tham số:

| Tên | Bắt buộc | Mô tả |
|---|---|---|
| `telegram_id` | Có | Telegram ID người nhận. |
| `type` | Có | `main`, `speedup` để giảm thời gian ca, hoặc `harvest` để thu hoạch. |
| `event_id` | Có | ID duy nhất, ổn định khi AdsGram gửi lại callback. |
| `secret` | Có | Phải khớp với `adsgram_secret` của game. |

Callback lặp lại cùng `event_id` không cộng thưởng lần nữa. Dùng HTTPS, giữ `secret` bí mật và tránh ghi giá trị query này vào access log.
Sau khi xác thực secret, Backend ghi loại callback, event ID, kết quả và lỗi nghiệp vụ vào `adsgram_callback_logs`; secret không được lưu trong bảng log.

Response thành công:

```json
{
  "ok": true
}
```

## Postback Monetag (server-to-server)

### `GET /ads/monetag/postback`

Tìm game đang bật Monetag theo `zone_id`; callback không dùng header Telegram. Các query parameters gồm `secret`, `ymid`, `telegram_id`, `event_type`, `reward_event_type`, `zone_id`, `sub_zone_id`, `request_var` và `estimated_price`. Secret phải khớp với `games.monetag_secret`.

Chỉ `reward_event_type=valued` được xử lý. `ymid` có unique index trong `monetag_postback_logs`, nên các lần retry hoặc event `impression`/`click` trùng một lượt không cộng thưởng lặp lại. `request_var` nhận `main`, `speedup`, `harvest`; Rewarded Popup được nhận diện bằng `pop_bonus` hoặc hậu tố `_pop_bonus`. Reward Popup trả 10% `ad_reward_amount` (tối thiểu 1 đơn vị) và áp dụng cooldown theo `games.ad_cooldown_minutes` (trạng thái còn lại được trả trong `POST /auth/me` qua `user.pop_bonus_cooldown_remaining_seconds`). Lượt `speedup` (cả AdsGram và Monetag) cũng dùng cooldown theo `games.ad_cooldown_minutes` và trả thời gian chờ còn lại qua `user.speedup_cooldown_remaining_seconds`.

Ví dụ kiểm thử:

```powershell
curl.exe -G "https://<domain>/api/ads/monetag/postback" `
  --data-urlencode "secret=<MONETAG_SECRET>" `
  --data-urlencode "ymid=coffee_123456_main_1730000000_abcd" `
  --data-urlencode "telegram_id=123456" `
  --data-urlencode "event_type=impression" `
  --data-urlencode "reward_event_type=valued" `
  --data-urlencode "zone_id=<MONETAG_ZONE_ID>" `
  --data-urlencode "sub_zone_id=123" `
  --data-urlencode "request_var=main" `
  --data-urlencode "estimated_price=0.01"
```

Secret không được lưu trong bảng log; log ứng dụng cũng che giá trị secret. Callback đã xử lý, bị từ chối theo quy tắc thưởng hoặc trùng `ymid` đều trả HTTP 200; secret sai hoặc zone chưa bật trả HTTP 403.

## Lỗi và mã trạng thái

Lỗi validation trả HTTP `422`:

```json
{
  "message": "Dữ liệu không hợp lệ.",
  "errors": {
    "sub_amount": ["Vui lòng nhập số vật phẩm."]
  }
}
```

Lỗi nghiệp vụ trả JSON dạng:

```json
{
  "message": "Không đủ số dư để đổi vật phẩm."
}
```

Các status thường gặp: `400` thiếu `X-Game-Slug`; `401` init data sai/hết hạn; `403` sai platform, thiếu quyền admin hoặc callback secret sai; `404` game/người chơi không tồn tại; `409` thao tác chưa sẵn sàng hoặc đã xử lý; `422` input/nghiệp vụ không hợp lệ; `429` vượt giới hạn; `502` lỗi dịch vụ Telegram/Cloudflare; `503` cấu hình game hoặc dịch vụ còn thiếu.

## Cấu hình vận hành

Thiết lập token bot và AdsGram secret theo game trong `.env` trước khi seed; ví dụ `TELEGRAM_COFFEE_BOT_TOKEN`, `TELEGRAM_CHICKEN_BOT_TOKEN`, `ADS_COFFEE_SECRET`, `ADS_CHICKEN_SECRET` và `TURNSTILE_SECRET_KEY`. Danh sách kênh yêu cầu tham gia được lưu trong `games.required_channels`. Bật quyền admin bằng cách đặt `users.is_admin=true` cho user trong game tương ứng.

Khởi tạo schema và hai game mẫu:

```bash
php artisan migrate --seed
```
