-- Таблица для приёма данных из Kafka
CREATE TABLE IF NOT EXISTS telemetry_queue (
    user_id String,
    timestamp DateTime,
    response_time UInt32,
    battery_level_change Float64,
    movement_type String
) ENGINE = Kafka
SETTINGS kafka_broker_list = 'kafka:9092',
         kafka_topic_list = 'bionicpro_cdc.public.telemetry',
         kafka_group_name = 'clickhouse_consumer',
         kafka_format = 'JSONEachRow';

-- Материализованное представление для витрины
CREATE MATERIALIZED VIEW IF NOT EXISTS telemetry_mv
ENGINE = SummingMergeTree()
ORDER BY (user_id, date)
AS SELECT
    user_id,
    toDate(timestamp) as date,
    count() as movements_count,
    avg(response_time) as avg_response_time,
    avg(battery_level_change) as battery_drain
FROM telemetry_queue
GROUP BY user_id, date;

-- Финальная витрина для отчётов
CREATE TABLE IF NOT EXISTS reports_mart (
    user_id String,
    date Date,
    movements_count UInt32,
    avg_response_time Float64,
    battery_drain Float64
) ENGINE = MergeTree()
ORDER BY (user_id, date);