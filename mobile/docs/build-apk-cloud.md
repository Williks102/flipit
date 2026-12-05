# Compiler l'APK Android dans le conteneur cloud

Procédure utilisée pour fabriquer l'APK de Flip'it **sans compte Expo** (pas d'EAS Build), directement avec Gradle dans le conteneur de la session.

## Symptômes rencontrés

| # | Symptôme | Cause |
|---|----------|-------|
| 1 | `HTTP 429 Too Many Requests` sur `repo.maven.apache.org` (ex. `kotlin-gradle-plugin-2.2.0.pom`) | Maven Central limite le débit de l'adresse réseau partagée du conteneur : le build s'arrête avant de compiler. |
| 2 | Le plugin React Native exige **Java 17**, seul Java 21 est présent, le téléchargement automatique de JDK est bloqué | Le proxy refuse le téléchargement des toolchains. |
| 3 | Le miroir ne suffisait pas : le portail de plugins Gradle redirigeait lui-même vers Maven Central | Les plugins étaient résolus avant l'ajout du miroir. |

## Solutions

### 1. Rediriger Maven Central vers le miroir de Google (après accord de l'utilisateur)

Un script d'initialisation Gradle **global à la machine** (hors dépôt) réécrit les dépôts Maven Central vers `https://maven-central.storage-download.googleapis.com/maven2`, un miroir public de Maven Central.

> Ce changement modifie la source des dépendances compilées : une première tentative a été refusée par le contrôle d'autorisation, puis appliquée avec l'accord explicite de l'utilisateur. Ne l'appliquer que s'il est donné.

Fichier : `~/.gradle/init.d/central-mirror.gradle`

Points clés :
- Dépôts de **plugins** (ordre) : (1) portail Gradle limité aux « marqueurs de plugins » (`*.gradle.plugin`) et au groupe `org.gradle.toolchains` ; (2) miroir Google ; (3) portail Gradle d'origine en dernier recours.
- Dépendances de build et de projet : Maven Central **et** portail Gradle sont redirigés vers le miroir.
- Les dépôts du script (`plugin-portal-direct`, `central-mirror`, `plugin-portal-fallback`) sont exclus de la réécriture pour éviter une boucle.

Contenu complet : voir l'annexe.

### 2. Java 17 en plus de Java 21

Installer JDK 17 depuis les paquets Ubuntu (`openjdk-17-jdk`), puis indiquer à Gradle où trouver les JDK et lui interdire de télécharger :

```
-Dorg.gradle.java.installations.paths=/usr/lib/jvm/java-17-openjdk-amd64,/usr/lib/jvm/java-21-openjdk-amd64
-Dorg.gradle.java.installations.auto-download=false
```

### 3. Commande de build

```bash
cd mobile/android
./gradlew assembleRelease \
  -PreactNativeArchitectures=arm64-v8a \
  -Dorg.gradle.jvmargs="-Xmx4g -XX:MaxMetaspaceSize=1g" \
  -Dorg.gradle.java.installations.paths=/usr/lib/jvm/java-17-openjdk-amd64,/usr/lib/jvm/java-21-openjdk-amd64 \
  -Dorg.gradle.java.installations.auto-download=false \
  --no-daemon --console=plain
```

- `arm64-v8a` seulement : APK plus léger et build plus rapide (≈ 3 min une fois le cache rempli).
- Résultat : `mobile/android/app/build/outputs/apk/release/app-release.apk`.
- Si un 429 survient encore : relancer, le cache Gradle (`~/.gradle/caches`) conserve ce qui est déjà téléchargé et chaque tentative avance.

## Limites à connaître

- L'APK est signé avec la clé **debug** (`debug.keystore`) : suffisant pour une installation manuelle, **refusé par Google Play**. Pour Play : générer un AAB (`./gradlew bundleRelease`) signé avec une clé d'envoi à soi, gardée hors du dépôt.
- Le script d'initialisation et le cache sont propres à la session : si le conteneur est recréé, il faut les recréer.
- Sur un ordinateur personnel (Android Studio, Java 17, pas de proxy), rien de tout cela n'est nécessaire : `./gradlew assembleRelease` suffit.

## Annexe : `~/.gradle/init.d/central-mirror.gradle`

```groovy
// Environnement cloud : Maven Central limite le débit (HTTP 429) pour l'adresse partagée.
// Avec l'accord explicite de l'utilisateur, on redirige Maven Central vers le miroir de Google.
//
// - Dépôts de plugins (pluginManagement), dans cet ordre :
//     1. portail Gradle, limité aux « marqueurs de plugins » et au groupe org.gradle.toolchains
//        (ils n'y sont pas redirigés vers Maven Central) ;
//     2. miroir de Google (remplace Maven Central) ;
//     3. portail Gradle d'origine, en dernier recours, pour les plugins qui n'existent que chez lui.
// - Dépendances de build et de projet : Maven Central ET portail -> miroir (le portail redirige
//   lui-même vers Maven Central, donc vers le même 429).
// Configuration locale à cette machine, hors du dépôt.
def mirror = 'https://maven-central.storage-download.googleapis.com/maven2'
def portal = 'https://plugins.gradle.org/m2'
def ownRepos = ['plugin-portal-direct', 'central-mirror', 'plugin-portal-fallback']

def rewrite = { repos, boolean includePortal ->
    repos.configureEach { repo ->
        if (repo instanceof MavenArtifactRepository && !(repo.name in ownRepos)) {
            def url = repo.url.toString()
            if (url.startsWith('https://repo.maven.apache.org/maven2')
                    || url.startsWith('https://repo1.maven.org/maven2')
                    || (includePortal && url.startsWith(portal))) {
                repo.url = mirror
            }
        }
    }
}

beforeSettings { settings ->
    def plugins = settings.pluginManagement.repositories
    rewrite(plugins, false)
    rewrite(settings.dependencyResolutionManagement.repositories, true)

    plugins.maven {
        name = 'plugin-portal-direct'
        url = portal
        content {
            includeModuleByRegex('.*', '.*\\.gradle\\.plugin')
            includeGroup 'org.gradle.toolchains'
        }
    }
    plugins.maven { name = 'central-mirror'; url = mirror }
    plugins.maven { name = 'plugin-portal-fallback'; url = portal }
}

allprojects {
    rewrite(buildscript.repositories, true)
    rewrite(repositories, true)
}
```
