pipeline {
    agent any

    environment {
        IMAGE_NAME             = 'rizqydharmawan/stokaman'
        DB_PASS_CREDENTIALS_ID = 'stokaman-db-password'
        DOCKER_CREDENTIALS_ID  = 'stokaman-dockerhub-credentials'
        TRIVY_BIN              = 'C:\\Users\\rizqy\\AppData\\Local\\Microsoft\\WinGet\\Packages\\AquaSecurity.Trivy_Microsoft.Winget.Source_8wekyb3d8bbwe\\trivy.exe'
    }

    options {
        timestamps()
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
                    docker build -t ${IMAGE_NAME}:${BUILD_NUMBER} -t ${IMAGE_NAME}:latest .
                """
            }
        }

        stage('Test') {
            steps {
                withCredentials([string(credentialsId: "${DB_PASS_CREDENTIALS_ID}", variable: 'DB_PASS')]) {
                    bat """
                        docker compose up -d --wait db
                        ping -n 11 127.0.0.1 >nul
                        docker exec -i -e MYSQL_PWD=%DB_PASS% stokaman-db mysql -uroot stokaman < database/schema.sql
                        docker exec -i -e MYSQL_PWD=%DB_PASS% stokaman-db mysql -uroot stokaman < database/seed.sql
                        docker run --rm --network stokaman-pipeline_default -e DB_HOST=db -e DB_DATABASE=stokaman -e DB_USERNAME=root -e DB_PASSWORD=%DB_PASS% ${IMAGE_NAME}:${BUILD_NUMBER} php tests/run_tests.php
                    """
                }
            }
        }

        stage('Security Scan (Trivy)') {
            steps {
                script {
                    def jsonReport = "trivy-report-build-${BUILD_NUMBER}.json"
                    def status = bat(
                        returnStatus: true,
                        script: """
                            set TRIVY_REPORT=
                            set "REPORT_JSON=${jsonReport}"
                            powershell -NoProfile -Command "Remove-Item Env:TRIVY_REPORT -ErrorAction SilentlyContinue; & '${TRIVY_BIN}' image --severity HIGH,CRITICAL --exit-code 1 --format json --output '${jsonReport}' '${IMAGE_NAME}:${BUILD_NUMBER}'"
                            set "TRIVY_EXIT_CODE=%ERRORLEVEL%"
                            echo TRIVY_EXIT_CODE=%TRIVY_EXIT_CODE%
                            if exist "%REPORT_JSON%" dir "%REPORT_JSON%"
                            exit /b %TRIVY_EXIT_CODE%
                        """
                    )
                    echo "Trivy returnStatus: ${status}"
                    if (status != 0) {
                        unstable("WARNING: Trivy menemukan kerentanan HIGH/CRITICAL atau gagal scan pada ${IMAGE_NAME}:${BUILD_NUMBER}. Cek artefak ${jsonReport}.")
                    }
                }
            }
        }

        stage('Push to Docker Hub') {
            steps {
                withCredentials([usernamePassword(credentialsId: "${DOCKER_CREDENTIALS_ID}", usernameVariable: 'DOCKER_USER', passwordVariable: 'DOCKER_PASS')]) {
                    bat """
                        docker logout
                        echo %DOCKER_PASS%| docker login -u %DOCKER_USER% --password-stdin || exit /b 1
                        docker push ${IMAGE_NAME}:${BUILD_NUMBER}
                        docker push ${IMAGE_NAME}:latest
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
            archiveArtifacts artifacts: "trivy-report-build-${BUILD_NUMBER}.json,trivy-report-build-*.json,trivy-report-build-*.txt", allowEmptyArchive: true
            bat 'docker logout || exit 0'
        }
        unstable {
            echo "Pipeline StokAman build #${BUILD_NUMBER} UNSTABLE (ada temuan security scan / quality gate)."
        }
    }
}