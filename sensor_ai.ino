#include <WiFi.h>
#include <HTTPClient.h>
#include <time.h>
#include <WiFiUdp.h>

const char* ssid = "yyy";
const char* password = "12345678";
const char* serverName = "https://erdim.ftiunwaha.my.id/sensor_ai/receive_data.php"; 
const int pirPin = 34; 
int lastMovementState = LOW; 
bool wifiConnected = false; 
const char* ntpServer = "pool.ntp.org";
const long  gmtOffset_sec = 25200; 
const int   daylightOffset_sec = 0;

void setup() {
  Serial.begin(115200);
  while(!Serial) {
    ; 
  }
  Serial.println("Starting Setup...");
  
  pinMode(pirPin, INPUT);
  Serial.println("PIR Pin configured as INPUT.");
  
  lastMovementState = digitalRead(pirPin);
  Serial.print("Initial PIR Pin State: ");
  Serial.println(lastMovementState);
  
  Serial.print("Connecting to WiFi: ");
  Serial.println(ssid);
  WiFi.begin(ssid, password);
  int attempts = 0;
  const int maxAttempts = 20; 
  while (WiFi.status() != WL_CONNECTED && attempts < maxAttempts) {
    delay(1000);
    Serial.print(".");
    attempts++;
  }
  
  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\nWiFi connected successfully!");
    Serial.print("IP address: ");
    Serial.println(WiFi.localIP());
    configTime(gmtOffset_sec, daylightOffset_sec, ntpServer);
    Serial.println("NTP Time Sync requested...");
    wifiConnected = true; 
  } else {
    Serial.println("\nFAILED to connect to WiFi after several attempts. Check credentials and network.");
    wifiConnected = false; 
  }
  Serial.println("Setup complete. Device is ready for motion detection.");
}

void loop() {
  int currentMovementState = digitalRead(pirPin);

  if (wifiConnected && currentMovementState == HIGH && lastMovementState == LOW) {
    Serial.println("Movement detected! (State changed from LOW to HIGH). Preparing to send data...");
    sendDataToServer("1"); 
  }

  lastMovementState = currentMovementState;

  if (WiFi.status() == WL_CONNECTED) {
      wifiConnected = true;
  } else {
      wifiConnected = false;
      Serial.println("WiFi connection lost.");
  }

  if (!wifiConnected) {
     Serial.println("WiFi is NOT connected. Cannot send data.");
  }

  delay(1000); 
}

void sendDataToServer(String data) {
  if (wifiConnected) { 
    Serial.println("Attempting to connect to server...");
    HTTPClient http;
    
    http.begin(serverName); 
    http.addHeader("Content-Type", "application/x-www-form-urlencoded");
    
    struct tm timeinfo;
    String timestampStr = "0000-00-00 00:00:00"; 
    if(getLocalTime(&timeinfo)){
      char timeStr[21];
      strftime(timeStr, sizeof(timeStr), "%Y-%m-%d %H:%M:%S", &timeinfo);
      timestampStr = String(timeStr);
      Serial.println("Timestamp from ESP32: " + timestampStr);
    } else {
      Serial.println("NTP: Failed to obtain time, using server time fallback.");
    }

    String httpRequestData = "status=" + data + "&device_id=ESP32_PIR_01";
    if(timestampStr != "0000-00-00 00:00:00") {
        httpRequestData += "&timestamp=" + timestampStr;
    }
    
    int httpResponseCode = http.POST(httpRequestData);
    
    if (httpResponseCode > 0) {
      Serial.printf("HTTP Response code: %d\n", httpResponseCode);
      String response = http.getString();
      Serial.println("Server Response:");
      Serial.println(response);
    } else {
      Serial.printf("HTTP Error: %s (Code: %d)\n", http.errorToString(httpResponseCode).c_str(), httpResponseCode);
    }
    http.end(); 
  } else {
    Serial.println("Cannot send data: WiFi not connected (in sendDataToServer).");
  }
}