FROM apache/airflow:2.7.0

COPY requirements.txt /requirements.txt
RUN pip install -r /requirements.txt

COPY dags/ /opt/airflow/dags/