<?php
// --- Plik: misja.php ---
require_once __DIR__ . '/security.php';
$is_single_view = true; // Aby header i inne elementy wiedziały, że to podstrona
require_once __DIR__ . '/_header.php';
?>

<main>
    <section class="panel">
        <h2>O Misji Kapsuły Czasu 2112</h2>
        <div class="static-content">
            <p><strong>Naszym celem jest ocalenie tego, co ulotne, ale cenne. W cyfrowym świecie, gdzie treści żyją krótko, tworzymy archiwum myśli, idei, dźwięków i obrazów dla przyszłych pokoleń.</strong></p>
            
            <h3>Kim jest Komisja?</h3>
            <p>Komisja to anonimowa grupa pasjonatów historii, archiwistów, technologów i artystów. Działamy non-profit, zjednoczeni wspólną troską o cyfrowe dziedzictwo ludzkości. Naszym zadaniem jest weryfikacja nadsyłanych treści, dbanie o ich bezpieczeństwo oraz fizyczne archiwizowanie kapsuł czasu.</p>

            <h3>Proces Archiwizacji</h3>
            <p>Każdego roku, 21 grudnia, w dniu przesilenia zimowego, zebrane i zatwierdzone przez Komisję treści są kompilowane, szyfrowane za pomocą najsilniejszych dostępnych algorytmów i zapisywane na nośnikach o wysokiej trwałości (dyski SSD, specjalistyczne pendrive'y).</p>
            <p>Następnie, w kilku sekretnych, zróżnicowanych geograficznie lokalizacjach w Polsce i na świecie, kapsuły te są fizycznie zakopywane w ziemi. Miejsca te są własnością zaufanych Strażników Ziemi – osób, które udostępniły fragment swojego terenu na potrzeby misji.</p>
            
            <h3>Jak możesz pomóc?</h3>
            <ul>
                <li><strong>Dodaj swój wpis:</strong> Podziel się myślą, wspomnieniem, utworem muzycznym, zdjęciem, które Twoim zdaniem powinno przetrwać.</li>
                <li><strong>Zostań Strażnikiem Ziemi:</strong> Jeśli dysponujesz kawałkiem ziemi i chcesz stać się częścią naszej sieci, skontaktuj się z nami (link w przyszłości).</li>
                <li><strong>Wspieraj nas:</strong> W przyszłości planujemy uruchomienie możliwości wsparcia projektu, które pozwoli na zakup lepszych nośników i rozszerzenie działalności.</li>
            </ul>
            <p>Dziękujemy, że jesteś częścią tej podróży w czasie.</p>
        </div>
    </section>
</main>

<?php
require_once __DIR__ . '/_footer.php';
?>