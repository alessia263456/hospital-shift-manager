P47 · Schimb de ture între angajați, cu reguli și aprobări
Categoria D · Comunități & real-time · Dificultate ★★★★ · Efort estimat ~36h · Runda 2 · 1 student
Pe scurt: aplicație pentru un angajator real cu ture (restaurant, cafenea, call center, farmacie, magazin, secție de spital): planificarea turelor, cererile de schimb sau cedare între angajați, verificarea automată a regulilor (calificări, ore maxime, odihnă), aprobarea managerului și notificări în timp real.
🧑 Input uman obligatoriu
Un angajator real cu ture. Interviu cu managerul: cum face planificarea azi, cum se schimbă turele (grup, telefon), ce reguli trebuie respectate (ore maxime pe săptămână, odihnă între ture, cine poate fi casier / cine are atestat), ce se întâmplă când cineva nu vine. Interviu cu 3 angajați: ce i-ar face să folosească aplicația. Obții planificarea reală a unei luni (anonimizată). INTERVIEW.md + ROSTER.md.

Context real
Planificarea e pe o foaie în vestiar. Cineva vrea să schimbe tura de sâmbătă, scrie pe grup, doi răspund, managerul află luni și descoperă că cel care a preluat tura ar fi avut 14 ore în ziua aia. La sfârșit de lună, orele se numără de mână pentru salarii.
Cerințe funcționale (must)
Angajați cu roluri / calificări (casier, bucătar, atestat X), contract (ore pe săptămână), disponibilitate declarata, concedii.
Planificare: ture pe zile, cu roluri necesare și număr de oameni; generare asistată (propune din disponibilități și reguli), editare manuală, publicare, notificări.
Piața de ture: un angajat oferă o tură la schimb (cu o tură a altcuiva) sau la cedare (oricine eligibil); colegii văd ofertele în timp real, propun; sistemul validează fiecare propunere după reguli înainte să ajungă la manager.
Aprobare de manager (sau automată sub anumite condiții), cu termen; istoric complet al fiecărei ture (cine a avut-o și de ce s-a schimbat).
Absențe neanunțate: managerul marchează, sistemul propune înlocuitori eligibili și îi notifică în ordine, cu termen de răspuns.
Pontaj: check-in / check-out (QR sau cod), ore lucrate vs planificate, ore suplimentare, export pentru salarizare în formatul cerut de contabil.
Vizualizări: calendarul meu, calendarul echipei, cine e în tură acum.
Roluri: angajat, șef de tură, manager, admin.
Cerințe tehnice specifice
Validarea regulilor e o funcție pură peste planificarea întreagă (nu doar tura schimbată), testată pe cazuri construite manual pentru fiecare regulă.
Piața de ture e în timp real (SSE / WebSocket); două acceptări simultane pentru aceeași ofertă nu reușesc amândouă (test).
Lanțul de notificare a înlocuitorilor are stare persistată și supraviețuiește restart-ului (test cu timp simulat).
Exportul de salarizare e testat pe luna reală din ROSTER.md față de calculul manual al managerului.
🌀 Twist: schimbul în lanț și regula de odihnă
Un schimb A↔B poate fi invalid pentru B (ar depăși orele săptămânale), dar valid ca lanț A→B→C (B ia tura lui A, C ia tura lui B). Aplicația trebuie să găsească și să propună lanțuri scurte (maxim 3) care fac schimbul posibil, să valideze fiecare verigă după regulile reale (odihna minimă între ture inclusiv peste miezul nopții și peste granița săptămânii, ore maxime pe zi / săptămână / lună, calificări necesare pe tură, cine nu poate lucra cu cine) și să le prezinte managerului cu explicație. Un schimb aprobat care devine invalid ulterior (cineva își ia concediu) e detectat și semnalat. Regulile le iei din contractul și practica reală a angajatorului.

Variabilele tale
Angajatorul real, rolurile și luna de planificare.
Regulile reale (odihnă, ore maxime, calificări, incompatibilități).
Condițiile pentru aprobare automată.
✅ Definition of Done
Luna reală e în sistem pe live; minim 5 angajați reali (sau colegi în rol) au făcut schimburi.
Fiecare regulă are teste; schimbul în lanț e găsit pe un caz construit (test).
Două acceptări simultane nu reușesc amândouă (test).
Exportul de salarizare pe luna reală e identic cu calculul managerului (sau diferența e explicată).
Managerul a validat regulile; feedback-ul e în INTERVIEW.md.

La susținere te întrebăm
B termină duminică la 23:00 și ar lua tura lui A de luni la 06:00, cu odihnă minimă de 11 ore: valid? Unde în cod?
Cum găsești un lanț A→B→C și când te oprești din căutat?
Ce se întâmplă cu un schimb aprobat dacă C își ia concediu între timp?
