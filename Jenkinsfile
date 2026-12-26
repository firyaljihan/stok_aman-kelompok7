pipeline {
    agent any

    environment {
        IMAGE = 'rizqydharmawan/stokaman'
        DOCKER_CREDENTIALS_ID = 'stokaman-dockerhub-credentials'
        DB_PASS_CREDENTIALS_ID = 'stokaman-db-password'
        TRIVY_BIN = 'C:\\Users\\rizqy\\AppData\\Local\\Microsoft\\WinGet\\Packages\\AquaSecurity.Trivy_Microsoft.Winget.Source_8wekyb3d8bbwe\\trivy.exe'
        COMPOSE_NET = 'stokaman-pipeline_default'
        DB_HOST = 'db'
        DB_NAME = 'stokaman'
        DB_USER = 'root'
        TRIVY_REPORT = "trivy-report-build-${BUILD_NUMBER}.txt"
    }

    options {
        timestamps()
        disableConcurrentBuilds()
    }

    triggers {
        githubPush()
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }

        stage('Build Image') {
            steps {
                bat """
                    set DOCKER_BUILDKIT=0
                    docker build -t %IMAGE%:%BUILD_NUMBER% -t %IMAGE%:latest .
                """
            }
        }

        stage('Test') {
            steps {
                withCredentials([string(credentialsId: "${DB_PASS_CREDENTIALS_ID}", variable: 'DB_PASS')]) {
                    bat """
                        docker compose up -d --wait db
                        ping -n 11 127.0.0.1 >nul
                        docker exec -i -e MYSQL_PWD=%DB_PASS% stokaman-db mysql -u%DB_USER% %DB_NAME% < database/schema.sql
                        docker exec -i -e MYSQL_PWD=%DB_PASS% stokaman-db mysql -u%DB_USER% %DB_NAME% < database/seed.sql
                        docker run --rm --network %COMPOSE_NET% -e DB_HOST=%DB_HOST% -e DB_DATABASE=%DB_NAME% -e DB_USERNAME=%DB_USER% -e DB_PASSWORD=%DB_PASS% %IMAGE%:%BUILD_NUMBER% php tests/run_tests.php
                    """
                }
            }
        }

        stage('Security Scan (Trivy)') {
            steps {
                script {
                    def status = bat(
                        returnStatus: true,
                        script: """
                            "%TRIVY_BIN%" image --severity HIGH,CRITICAL --exit-code 1 --format table --output "%TRIVY_REPORT%" %IMAGE%:%BUILD_NUMBER%
                        """
                    )
                    if (status != 0) {
                        unstable("Trivy menemukan kerentanan HIGH/CRITICAL pada ${env.IMAGE}:${env.BUILD_NUMBER}. Cek artefak ${env.TRIVY_REPORT}.")
                    }
                }
            }
        }

        stage('Push to Docker Hub') {
            steps {
                withCredentials([usernamePassword(
                    credentialsId: "${DOCKER_CREDENTIALS_ID}",
                    usernameVariable: 'DOCKER_USER',
                    passwordVariable: 'DOCKER_PASS'
                )]) {
                    bat """
                        docker logout
                        echo %DOCKER_PASS%| docker login -u %DOCKER_USER% --password-stdin || exit /b 1
                        docker push %IMAGE%:%BUILD_NUMBER%
                        docker push %IMAGE%:latest
                    """
                }
            }
        }

        stage('Deploy') {
            steps {
                bat """
                    docker compose pull app
                    docker compose up -d --remove-orphans
                """
            }
        }

        stage('Smoke Test') {
            steps {
                bat """
                    curl -f http://localhost:8000/health.php || curl -f http://localhost:8000/health
                """
            }
        }

        stage('Verify') {
            steps {
                bat """
                    docker compose ps
                """
            }
        }
    }

    post {
        always {
            archiveArtifacts artifacts: 'trivy-report-build-*.txt', allowEmptyArchive: true
            bat "docker logout || exit 0"
        }
        success {
            echo "Pipeline StokAman build #${BUILD_NUMBER} berhasil!"
        }
        unstable {
            echo "Pipeline StokAman build #${BUILD_NUMBER} UNSTABLE (ada temuan security scan / quality gate)."
        }
        failure {
            echo "Pipeline StokAman build #${BUILD_NUMBER} gagal. Cek log tiap stage."
        }
    }
}