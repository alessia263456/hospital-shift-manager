## 2026-12-06 · Deployment automat pe AWS 
Unealta: Codex (comanda: /plan, iar apoi /build). 
Ce am cerut (pe scurt): Implementarea deployment-ului automat pe AWS Lightsail, folosing GitHub Actions, respectând cerințele laboratorului.
Ce am primit: Un plan de implementare care includea și configurațiile manuale necesare în AWS și GitHub.
Ce am făcut cu ea: Am analizat și aprobat planul, am configurat manual setările necesare și am cerut remedierea problemelor întâlnite (primul deploy a fost failed). Am verificat rezultatul deployment-ului manual și funcționarea aplicației pe grafic-smart.me.

## 2026-12-07 - 2026-12-08 · Clarificare requirements proiect
Unealta: Codex (comanda: interview me). 
Ce am cerut (pe scurt): întrebări prin care să se clarifice scopul proiectului și modul în care vreau să construiesc aplicația.
Ce am primit: Peste 100 de întrebări legate de clarificări asupra interviului cu asistentul șef și cu cei 3 angajați, și decizii legate de aplicație.
Ce am făcut cu ea: Am răspuns pe rând la fiecare întrebare, pentru a clarifica detaliile despre proiect. Întrebările la care nu am răspuns rămân în OPEN-QUESTIONS.md și le voi relua în momentul în care construiesc câte un feature.

## 2026-12-08 · Planificare și checklist
Unealta: Codex (comanda: /plan).
Ce am cerut (pe scurt): o planificare a proiectului pe bucăți mici
Ce am primit: docs/agents/plans/p47-implementation-roadmap.md, docs/DAILY-PLAN.md
Ce am făcut cu ea: Am verificat planificarea, am adus ajustări astfel încât fiecare parte realizată să poată fi verificată pe interfață.

## 2026-12-08 · Interviu design
Unealta: Codex (comanda: interview me).
Ce am cerut (pe scurt): un interviu prin care să stabilesc detalii de design pentru proiect
Ce am primit: întrebări legate de font, culori, tonul aplicației
Ce am făcut cu ea: am găsit o paletă de culori calmă și potrivită pentru aplicația mea, am ales fontul și am stabilit design-ul. La final, am cerut generarea unei pagini în Figma pentru a vizualiza aceste decizii.

## 2026-12-09 · Schema DB
Unealta: Codex (comanda: /plan apoi /build).
Ce am cerut (pe scurt): Schema relațională a bazei de date PostgreSQL.
Ce am primit: O schemă detaliată cu tabele, relații, constrângeri și diagrame.
Ce am făcut cu ea: Am analizat schema și am cerut mai multe modificări. Am cerut împârțirea diagramei inițiale în mai multe diagrame mai mici pentru a fi ușor de înțeles.

## 2026-12-09 - 2026-12-10 · Implementare autentificare funcțională pe url-ul live
Unealta: Codex (comanda: /plan, apoi /build).
Ce am cerut (pe scurt): Implemntarea autentificării cu cele 4 roluri, interfața de login, structura comună a aplicației conform mock-urilor aprobate, teste automate și deploy.
Ce am primit: Login funcțional, cu interfața din mock-uri pe grafic-smart.me.
Ce am făcut cu ea: Am verificat implementarea pe url-ul live.

## 2026-12-10 · Crearea conturilor pentru testare
Unealta: Codex (prompt liber).
Ce am cerut (pe scurt): Comenzi prin care să pot crea conturi pentru aplicația live.
Ce am primit: Comenzi Arisan dedicate conturilor de test.
Ce am făcut cu ea: Am creat conturile și am verificat autentificarea, menținerea autentificării la refresh și deconectarea pe desktop și mobil.

## 2026-12-10 · Implementare Gestionare personal
Unealta: Codex (comanda: /plan, apoi /build).
Ce am cerut (pe scurt): Implementarea ecranului pentru gestionarea personalului, după mock-ul aprobat anterior.
Ce am primit: Un ecran funcțional pentru gestionarea personalului și a atribuților suplimentare.
Ce am făcut cu ea: Am verificat local modificările și am cerut îmbunătățiri pentru interfață.

## 2026-12-11 · Îmbunătățiri pentru meniul lateral și gestionarea personalului
Unealta: Codex (comanda: /build).
Ce am cerut (pe scurt): Ajustări de interfață conform mock-urilor aprobate pentru meniul lateral, login și ecranul Personal.
Ce am primit: Meniu lateral cu pictograme clare și poziție fixă, ilustrație de login extinsă până la ziua 30, eliminarea intrării redundante pentru atribuții suplimentare din meniul Admin, editor în masă cu salvare atomică pentru cele două atribuții fixe și filtru după profesie combinat cu căutarea după nume și e-mail.
Ce am făcut cu ea: Am inspectat interfața local și am cerut îmbunătățirea indicației pentru selectarea angajatului în editorul de atribuții suplimentare.

## 2026-12-13 · Includerea shadcn/ci în proiect
Unealta: Codex (prompt liber).
Ce am cerut (pe scurt): Includerea librăriei shadcn/ci pentru frontend, fără modificări la ecranele existente
Ce am primit: Un plan de integrare care păstrează designul existent, variabilele CSS și mecanismul de light/dark mode.
Ce am făcut cu ea: Am aprobat planul, dar am cerut suplimentar realizarea capturilor de ecran înainte și după integrare. Am verificat manual că ecranele existente au rămas neschimbate după integrare.

## 2026-12-15 · Implementare versiune inițială planificare
Unealta: Codex (comanda: /plan, apoi /build).
Ce am cerut (pe scurt): Implementarea ecranului pentru planificare, după mock-ul aprobat anterior.
Ce am primit: Un ecran funcțional, unde asistentul șef poate marca preferințe de tură, concedii, evenimente pentru angajați.
Ce am făcut cu ea: Am verificat local implementarea, am testat manual funcționalitățile implementate și am cerut unele îmbunătățiri la interfață, legate de culori.

## 2026-12-20 · Finalizare planificare asistată și deployment
Unealta: Codex (comanda: /plan, apoi /build).
Ce am cerut (pe scurt): Finalizarea fluxului de planificare asistată, corectarea problemelor identificate la testarea manuală, îmbunătățirea interfeței și rezolvarea problemelor de CI/CD.
Ce am primit: Un modul de planificare, care permite introducerea manuală a turelor, generarea graficului, corectarea, publicarea și modificarea ulterioară a acestuia.
Ce am făcut cu ea: Am testat manual fluxul de planificare, am identificat probleme de funcționalitate și interfață, am stabilit comportamentul dorit și am verificat corecțiile. Am aprobat implementarea finală și deployment.