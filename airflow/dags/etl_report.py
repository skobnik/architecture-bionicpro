from datetime import datetime, timedelta
from airflow import DAG
from airflow.operators.python import PythonOperator
from clickhouse_driver import Client
import psycopg2

default_args = {
    'owner': 'bionicpro',
    'depends_on_past': False,
    'start_date': datetime(2024, 1, 1),
    'retries': 1,
    'retry_delay': timedelta(minutes=5),
}

def extract_from_crm():
    conn = psycopg2.connect(
        host='postgres',
        database='bionicpro',
        user='bionicpro',
        password='bionicpro123'
    )
    cur = conn.cursor()
    cur.execute("""
        SELECT user_id, name, email, created_at
        FROM users
        WHERE user_type = 'prosthetic_user'
    """)
    users = cur.fetchall()
    cur.close()
    conn.close()
    
    with open('/tmp/crm_users.json', 'w') as f:
        import json
        json.dump([{'user_id': u[0], 'name': u[1], 'email': u[2], 'created_at': str(u[3])} for u in users], f)

def load_to_clickhouse():
    client = Client(host='clickhouse')
    
    client.execute("""
        CREATE TABLE IF NOT EXISTS reports_mart (
            user_id String,
            date Date,
            movements_count UInt32,
            avg_response_time Float64,
            battery_drain Float64
        ) ENGINE = MergeTree()
        ORDER BY (user_id, date)
    """)
    
    client.execute("""
        INSERT INTO reports_mart (user_id, date, movements_count, avg_response_time, battery_drain)
        SELECT 
            user_id,
            toDate(timestamp) as date,
            count(*) as movements_count,
            avg(response_time) as avg_response_time,
            avg(battery_level_change) as battery_drain
        FROM telemetry
        WHERE timestamp >= now() - INTERVAL 1 DAY
        GROUP BY user_id, date
    """)

with DAG(
    'bionicpro_etl',
    default_args=default_args,
    description='ETL для отчётов BionicPRO',
    schedule_interval='0 */6 * * *',
    catchup=False,
) as dag:
    
    extract_task = PythonOperator(
        task_id='extract_from_crm',
        python_callable=extract_from_crm
    )
    
    load_task = PythonOperator(
        task_id='load_to_clickhouse',
        python_callable=load_to_clickhouse
    )
    
    extract_task >> load_task