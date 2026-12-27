import java.util.Base64
import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Release signing, as in the POS apps (pos/apps/waiter): android/key.properties (storeFile, storePassword, keyAlias,
// keyPassword; git-ignored) is written by the release workflow (release-partner.yml, wave H3-3) from its secrets.
// Without the file nothing changes: debug builds are untouched and a local or CI `flutter build apk --release` signs
// with the debug key. The release workflow sets ORG_GRADLE_PROJECT_requireReleaseSigning so that a missing file fails
// the build instead of falling back to the debug key. No key and no keystore is in the repository.
val keyPropertiesFile = rootProject.file("key.properties")
val keyProperties = Properties()
if (keyPropertiesFile.exists()) {
    keyPropertiesFile.inputStream().use { keyProperties.load(it) }
} else if (project.hasProperty("requireReleaseSigning")) {
    throw GradleException("imzo kaliti hali yo'q: android/key.properties topilmadi")
}

// Firebase without google-services.json (docs/PHASE8_PLAN.md section 3; the courier app's bridge). Flutter hands
// every --dart-define to Gradle in the `dart-defines` property (each `NAME=value` base64-encoded, comma-separated).
// The same four values the Dart side reads (lib/src/platform/push.dart) are written here as the string resources the
// Firebase SDK reads at process start (FirebaseOptions.fromResource: google_app_id, google_api_key,
// gcm_defaultSenderId, project_id), which is what the google-services plugin would generate from the JSON file.
// They are needed natively above all: an alert push starts a process in which no Dart code ever runs
// (alert/AlertMessagingService.kt). Without the defines no resource is generated, Firebase finds no options, stays
// uninitialised, and push is off.
val dartDefines: Map<String, String> = (project.findProperty("dart-defines") as String?)
    .orEmpty()
    .split(",")
    .filter { it.isNotEmpty() }
    .mapNotNull { encoded ->
        try {
            String(Base64.getDecoder().decode(encoded), Charsets.UTF_8)
        } catch (_: IllegalArgumentException) {
            null
        }
    }
    .mapNotNull { define ->
        val at = define.indexOf('=')
        if (at <= 0) null else define.substring(0, at) to define.substring(at + 1)
    }
    .toMap()
val firebaseResources: Map<String, String> = mapOf(
    "google_app_id" to "FIREBASE_APP_ID",
    "google_api_key" to "FIREBASE_API_KEY",
    "gcm_defaultSenderId" to "FIREBASE_SENDER_ID",
    "project_id" to "FIREBASE_PROJECT_ID",
)
val firebaseConfigured: Boolean = firebaseResources.values.all { !dartDefines[it].isNullOrEmpty() }

// The field test's switches (sound path, forced fallback service, the app's own Do Not Disturb rule) exist only in
// a build labelled `field-test`: the same --dart-define the Dart side reads (AppConfig.buildLabel) becomes the one
// resource the Kotlin side reads (alert/AlertSettings.kt). Every other build ignores stored values.
val fieldTestBuild: Boolean = dartDefines["RIZQIM_BUILD_LABEL"] == "field-test"

// The Firebase BoM the firebase_core plugin pins (its android/gradle.properties); read from the plugin's project so
// that the two can never disagree
val firebaseSdkVersion: String = rootProject.findProject(":firebase_core")?.findProperty("FirebaseSDKVersion")?.toString()
    ?: throw GradleException("firebase_core plugin (FirebaseSDKVersion) topilmadi")

android {
    namespace = "uz.rizqim.partner"
    // 37, not flutter.compileSdkVersion (36): androidx.core 1.19 (flutter_local_notifications 23, permission_handler
    // 14) declares minCompileSdk 37. compileSdk only selects the API surface the code is compiled against; the
    // behaviour the system applies follows targetSdk below.
    compileSdk = 37
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        // Required by flutter_local_notifications (its README, "Gradle setup")
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        applicationId = "uz.rizqim.partner"
        // docs/PHASE8_PLAN.md section 3: minSdk 26 (Android 8.0), targetSdk 36 (Android 16)
        minSdk = 26
        targetSdk = 36
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        versionCode = flutter.versionCode
        versionName = flutter.versionName

        resValue("bool", "alert_field_test", fieldTestBuild.toString())
        if (firebaseConfigured) {
            for ((resource, define) in firebaseResources) {
                resValue("string", resource, dartDefines.getValue(define))
            }
        }
    }

    buildFeatures {
        // resValue() above; the feature is off by default since AGP 9
        resValues = true
    }

    signingConfigs {
        if (keyPropertiesFile.exists()) {
            create("release") {
                storeFile = rootProject.file(keyProperties.getProperty("storeFile"))
                storePassword = keyProperties.getProperty("storePassword")
                keyAlias = keyProperties.getProperty("keyAlias")
                keyPassword = keyProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            // The real key when key.properties exists; otherwise the debug key, so `flutter run --release` works locally.
            signingConfig = signingConfigs.findByName("release") ?: signingConfigs.getByName("debug")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
    // AlertMessagingService extends the plugin's FlutterFirebaseMessagingService, whose parent and whose
    // RemoteMessage are Firebase classes the plugin keeps to itself (`implementation`). Compile-only, at the version
    // the plugin itself resolves (firebase_core's FirebaseSDKVersion): the classes that ship are the plugin's.
    compileOnly(platform("com.google.firebase:firebase-bom:$firebaseSdkVersion"))
    compileOnly("com.google.firebase:firebase-messaging")

    // JVM tests of the alert rules (payload, seen store, receipt journal, handler): ./gradlew :app:testDebugUnitTest
    testImplementation("junit:junit:4.13.2")
}

flutter {
    source = "../.."
}
