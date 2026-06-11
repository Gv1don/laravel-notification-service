# Notification Service

Микросервис уведомлений с поддержкой массовых рассылок, приоритезации трафика и гарантированной доставкой.

## Технологический стек

| Компонент | Технология |
|-----------|------------|
| Язык | PHP 8.2 |
| Фреймворк | Laravel 11 |
| База данных | PostgreSQL 16 |
| Брокер сообщений | RabbitMQ 3.13 |
| Кэш/дедубликация | Redis 7 |
| Веб-сервер | Nginx |
| Контейнеризация | Docker + docker-compose |

## Архитектура

```
┌─────────┐     ┌──────────┐     ┌───────────┐     ┌──────────────┐
│ Client  │────▶│  Nginx   │────▶│ PHP-FPM   │────▶│ Notification │
│ (API)   │     │  :8090   │     │  (Laravel)│     │  Service     │
└─────────┘     └──────────┘     └───────────┘     └──────┬───────┘
                                                           │
                                              ┌────────────┼────────────┐
                                              ▼            ▼            ▼
                                       ┌──────────┐ ┌──────────┐ ┌──────────┐
                                       │ RabbitMQ │ │ Redis    │ │PostgreSQL│
                                       │ (Queues) │ │ (Cache/  │ │  (Data)  │
                                       │          │ │  Dedup)  │ │          │
                                       └──────────┘ └──────────┘ └──────────┘
                                            │
                                            ▼
                                     ┌──────────┐
                                     │  Worker  │
                                     │ (Consumer)│
                                     └──────────┘
```

### Очереди с приоритетами

- **`notifications.transactional`** — высокий приоритет (коды доступа, срочные уведомления)
- **`notifications.marketing`** — низкий приоритет (рассылки, промо)

Transactional-сообщения обрабатываются вне очереди, обгоняя маркетинговые.

### Статусы уведомлений

| Статус | Описание |
|--------|----------|
| `queued` | Сообщение принято и ожидает отправки |
| `sent` | Передано провайдеру |
| `delivered` | Подтверждено провайдером |
| `discarded` | Ошибка доставки (превышено число попыток) |

## Запуск

### Требования

- Docker 24+
- Docker Compose 2.20+

### Быстрый старт

```bash
# 1. Клонировать репозиторий
git clone <repo-url>
cd notification-service

# 2. Запустить все сервисы
docker-compose up -d

# 3. Выполнить миграции БД
docker-compose exec app php artisan migrate

# 4. Проверить статус
docker-compose ps
```

Сервис будет доступен по адресу: **http://localhost:8090**

### Управление

```bash
# Просмотр логов
docker-compose logs -f app
docker-compose logs -f worker

# Остановка
docker-compose down

# Перезапуск с пересборкой
docker-compose up -d --build

# Запуск тестов
docker-compose exec app ./vendor/bin/phpunit
```

## API

### 1. Отправка уведомлений

**Массовая рассылка** SMS или Email-сообщений.

```
POST /api/notifications/send
Content-Type: application/json

{
    "channel": "sms",
    "message": "Ваш код подтверждения: 1234",
    "recipient_ids": ["+79161234567", "+79167654321"],
    "priority": "transactional",
    "idempotency_key": "unique-request-id-123"
}
```

**Параметры:**

| Поле | Тип | Обязательный | Описание |
|------|-----|:--------:|----------|
| `channel` | string | ✓ | Канал: `sms` или `email` |
| `message` | string | ✓ | Текст сообщения (до 10000 символов) |
| `recipient_ids` | array | ✓ | Массив идентификаторов получателей (1-1000) |
| `priority` | string | ✗ | Приоритет: `transactional` (высокий) или `marketing` (низкий). По умолчанию: `marketing` |
| `idempotency_key` | string | ✗ | Ключ идемпотентности для защиты от дублирования |

**Успешный ответ (201):**

```json
{
    "batch_id": "550e8400-e29b-41d4-a716-446655440000",
    "total": 2,
    "notification_ids": [
        "550e8400-e29b-41d4-a716-446655440001",
        "550e8400-e29b-41d4-a716-446655440002"
    ]
}
```

**Пример с curl:**

```bash
curl -X POST http://localhost:8090/api/notifications/send \
  -H "Content-Type: application/json" \
  -d '{
    "channel": "email",
    "message": "Welcome to our service!",
    "recipient_ids": ["user-1", "user-2"],
    "priority": "transactional",
    "idempotency_key": "welcome-email-batch-001"
  }'
```

### 2. История уведомлений подписчика

**Запрос истории** всех уведомлений для конкретного получателя.

```
GET /api/notifications/subscriber/{recipient_id}
```

**Успешный ответ (200):**

```json
{
    "recipient_id": "+79161234567",
    "total": 2,
    "notifications": [
        {
            "id": "uuid-1",
            "recipient_id": "+79161234567",
            "channel": "sms",
            "message": "Ваш код: 1234",
            "priority": "transactional",
            "status": "delivered",
            "batch_id": "batch-uuid",
            "attempts": 1,
            "error_message": null,
            "queued_at": "2024-01-01T10:00:00+00:00",
            "sent_at": "2024-01-01T10:00:01+00:00",
            "delivered_at": "2024-01-01T10:00:02+00:00",
            "discarded_at": null,
            "created_at": "2024-01-01T10:00:00+00:00"
        }
    ]
}
```

### 3. Статус конкретного уведомления

```
GET /api/notifications/{notification_id}
```

**Успешный ответ (200):**

```json
{
    "data": {
        "id": "uuid",
        "recipient_id": "user-1",
        "channel": "email",
        "message": "Test",
        "priority": "marketing",
        "status": "delivered",
        "batch_id": "batch-uuid",
        "attempts": 1,
        "error_message": null,
        "queued_at": "2024-01-01T10:00:00+00:00",
        "sent_at": "2024-01-01T10:00:01+00:00",
        "delivered_at": "2024-01-01T10:00:02+00:00",
        "discarded_at": null,
        "created_at": "2024-01-01T10:00:00+00:00"
    }
}
```

**Ответ при ненайденном уведомлении (404):**

```json
{
    "message": "Notification not found."
}
```

## Тестирование

### Запуск тестов

```bash
# Все тесты
docker-compose exec app ./vendor/bin/phpunit

# Feature-тесты
docker-compose exec app ./vendor/bin/phpunit --testsuite=Feature

# Integration-тесты
docker-compose exec app ./vendor/bin/phpunit --testsuite=Integration
```

### Тестовые сценарии

- **SendNotificationTest** — проверка API отправки, валидации, идемпотентности, истории
- **NotificationPriorityTest** — проверка маршрутизации по приоритетам (transactional vs marketing)
- **NotificationFlowTest** — интеграционный тест полного цикла: создание → очередь → отправка → статус

## Детали реализации

### Идемпотентность

Защита от повторной отправки реализована через Redis. При наличии `idempotency_key` в запросе система проверяет, не был ли он уже обработан. Ключ хранится 24 часа.

### Механизм retry

При сбое провайдера:
1. Увеличивается счетчик `attempts`
2. Сообщение возвращается в очередь (nack with requeue)
3. После 5 неудачных попыток статус меняется на `discarded`

### Гарантия доставки

- **At-least-once**: Consumer отправляет ACK только после успешной обработки
- **Exactly-once** (на уровне бизнес-логики): дедубликация через Redis + уникальный `idempotency_key`

### Провайдеры (моки)

Встроенные классы-заглушки `SmsProvider` и `EmailProvider` имитируют работу реальных провайдеров:
- Случайный успех/неудача (50% успеха для тестирования retry)
- Симуляция задержки доставки
- Возврат `provider_message_id`

## Postman-коллекция

Импортируйте в Postman:

```json
{
    "info": {
        "name": "Notification Service API",
        "schema": "https://schema.getpostman.com/json/collection/v2.1.0/"
    },
    "item": [
        {
            "name": "Send SMS Transactional",
            "request": {
                "method": "POST",
                "url": "http://localhost:8090/api/notifications/send",
                "header": [
                    {"key": "Content-Type", "value": "application/json"}
                ],
                "body": {
                    "mode": "raw",
                    "raw": "{\n    \"channel\": \"sms\",\n    \"message\": \"Your code: 123456\",\n    \"recipient_ids\": [\"+79161234567\"],\n    \"priority\": \"transactional\",\n    \"idempotency_key\": \"test-key-001\"\n}"
                }
            }
        },
        {
            "name": "Send Email Marketing",
            "request": {
                "method": "POST",
                "url": "http://localhost:8090/api/notifications/send",
                "header": [
                    {"key": "Content-Type", "value": "application/json"}
                ],
                "body": {
                    "mode": "raw",
                    "raw": "{\n    \"channel\": \"email\",\n    \"message\": \"Special offer just for you!\",\n    \"recipient_ids\": [\"user@example.com\", \"user2@example.com\"],\n    \"priority\": \"marketing\"\n}"
                }
            }
        },
        {
            "name": "Get Subscriber History",
            "request": {
                "method": "GET",
                "url": "http://localhost:8090/api/notifications/subscriber/+79161234567"
            }
        },
        {
            "name": "Get Notification Status",
            "request": {
                "method": "GET",
                "url": "http://localhost:8090/api/notifications/{notification_id}"
            }
        }
    ]
}
```
