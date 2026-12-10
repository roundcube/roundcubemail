<?php

/*
 +-----------------------------------------------------------------------+
 | Localization file of the Roundcube Webmail Enigma plugin              |
 |                                                                       |
 | Copyright (C) The Roundcube Dev Team                                  |
 |                                                                       |
 | Licensed under the GNU General Public License version 3 or            |
 | any later version with exceptions for skins & plugins.                |
 | See the README file for a full license statement.                     |
 +-----------------------------------------------------------------------+
*/

$labels['encryption'] = 'Šifrēšana';
$labels['enigmacerts'] = 'S/MIME sertifikāti';
$labels['enigmakeys'] = 'PGP atslēgas';
$labels['keysfromto'] = 'Atslēgas $from līdz $to no $count';
$labels['keyname'] = 'Nosaukums';
$labels['keyid'] = 'Atslēgas ID';
$labels['keyuserid'] = 'Lietotāja ID';
$labels['keytype'] = 'Atslēgas tips';
$labels['fingerprint'] = 'Pirkstu nospiedums';
$labels['subkeys'] = 'Apakšatslēgas';
$labels['keyprops'] = 'Atslēgas īpašības';
$labels['basicinfo'] = 'Pamatinformācija';
$labels['userids'] = 'Papildu lietotāji';
$labels['typepublickey'] = 'publiskā atslēga';
$labels['typekeypair'] = 'atslēgu pāris';
$labels['keyattfound'] = 'Šai vēstulei ir pievienota(-s) PGP atslēga(-s).';
$labels['keyattimport'] = 'Importēt atslēgu(-as)';
$labels['typesign'] = 'Parakstīt';
$labels['typeencrypt'] = 'Šifrēt';
$labels['typecert'] = 'Sertificēt';
$labels['typeauth'] = 'Autentifikācija';
$labels['subkeyid'] = 'ID';
$labels['subkeyalgo'] = 'Algoritms';
$labels['subkeycreated'] = 'Izveidots';
$labels['subkeyexpires'] = 'Derīga līdz';
$labels['subkeyusage'] = 'Pielietojums';
$labels['expiresnever'] = 'nekad';
$labels['unknown'] = 'nezināms';
$labels['uservalid'] = 'Derīgs';
$labels['userid'] = 'ID';
$labels['valid'] = 'derīgs';
$labels['supportencryption'] = 'Iespējot vēstuļu šifrēšanu un parakstīšanu';
$labels['supportsignatures'] = 'Iespējot vēstuļu parakstu pārbaudi';
$labels['supportdecryption'] = 'Iespējot vēstuļu atšifrēšanu';
$labels['signdefault'] = 'Pēc noklusējuma parakstīt visas vēstules';
$labels['encryptdefault'] = 'Pēc noklusējuma šifrēt visas vēstules';
$labels['attachpubkeydefault'] = 'Pēc noklusējuma pievienot manu publisko PGP atslēgu';
$labels['passwordtime'] = 'Privāto atslēgu paroles glabāt';
$labels['nminutes'] = '$m minūte(-es)';
$labels['wholesession'] = 'visu sesiju';
$labels['createkeys'] = 'Izveidot jaunu atslēgu pāri';
$labels['importkeys'] = 'Importēt atslēgu(-as)';
$labels['exportkeys'] = 'Eksportēt atslēgu(-as)';
$labels['keyactions'] = 'Darbības ar atslēgām...';
$labels['keyremove'] = 'Dzēst';
$labels['keydisable'] = 'Atspējot';
$labels['keyrevoke'] = 'Atsaukt';
$labels['keysend'] = 'Nosūtīt publisko atslēgu vēstulē';
$labels['keychpass'] = 'Mainīt paroli';
$labels['keyadd'] = 'Pievienot atslēgu';
$labels['newkeyident'] = 'Identitāte';
$labels['newkeypass'] = 'Parole';
$labels['newkeypassconfirm'] = 'Apstiprināt paroli';
$labels['newkeytype'] = 'Atslēgas tips';
$labels['rsa2048'] = 'RSA – 2048 biti';
$labels['rsa4096'] = 'RSA – 4096 biti';
$labels['ecckeypair'] = 'ECC (eliptiskā līkne)';
$labels['keygenerating'] = 'Ģenerē atslēgas...';
$labels['encryptionoptions'] = 'Šifrēšanas iestatījumi...';
$labels['encryptmsg'] = 'Šifrēt šo vēstuli';
$labels['signmsg'] = 'Digitāli parakstīt šo vēstuli';
$labels['sendunencrypted'] = 'Sūtīt nešifrētu';
$labels['enterkeypasstitle'] = 'Ievadiet atslēgas paroli';
$labels['enterkeypass'] = 'Lai atbloķētu lietotāja $user slepeno atslēgu ($keyid), nepieciešama paroles frāze.';
$labels['attachpubkeymsg'] = 'Pievienot manu publisko atslēgu';
$labels['keyexportprompt'] = 'Vai iekļaut slepenās atslēgas saglabātajā OpenPGP atslēgu failā?';
$labels['onlypubkeys'] = 'Eksportēt tikai publiskās atslēgas';
$labels['withprivkeys'] = 'Eksportēt slepenās atslēgas';
$labels['findkey'] = 'Meklēt atslēgu serveros';
$labels['keyimportlabel'] = 'Importēt no faila';
$labels['keyimportsearchlabel'] = 'Meklēt atslēgu serveros';
$labels['managekeys'] = 'Pārvaldīt PGP atslēgas';
$labels['identitymatchingprivkeys'] = 'Jūsu atslēgu saišķī ir saglabātas $nr atbilstošas PGP privātās atslēgas:';
$labels['identitynoprivkeys'] = 'Šai sūtītāja identitātei jūsu atslēgu saišķī vēl nav saglabātas PGP privātās atslēgas.';
$labels['arialabelkeyexportoptions'] = 'Atslēgu eksportēšanas iestatījumi';
$labels['arialabelkeysearchform'] = 'Atslēgu meklēšanas forma';
$labels['arialabelkeyoptions'] = 'Atslēgas iestatījumi';
$messages['sigvalid'] = 'Pārbaudīts $sender paraksts.';
$messages['sigvalidpartial'] = 'Pārbaudīts $sender paraksts, bet daļa vēstules teksta nav parakstīta.';
$messages['siginvalid'] = 'Nederīgs paraksts no $sender.';
$messages['sigunverified'] = 'Nepārbaudīts paraksts. Sertifikāts nav pārbaudīts. Sertifikāta ID: $keyid.';
$messages['signokey'] = 'Nepārbaudīts paraksts. Publiskā atslēga nav atrasta. Atslēgas ID: $keyid.';
$messages['sigerror'] = 'Nepārbaudīts paraksts. Iekšējā kļūda.';
$messages['decryptok'] = 'Vēstule atšifrēta.';
$messages['decrypterror'] = 'Atšifrēšana neizdevās.';
$messages['decryptnokey'] = 'Atšifrēšana neizdevās. Privātā atslēga netika atrasta. Atslēgas ID: $keyid.';
$messages['decryptnomdc'] = 'Atšifrēšana izlaista. Vēstulei nav integritātes aizsardzības.';
$messages['decryptbadpass'] = 'Atšifrēšana neizdevās. Nepareiza parole.';
$messages['decryptnopass'] = 'Atšifrēšana neizdevās. Nepieciešama atslēgas parole.';
$messages['decryptpartial'] = 'Vēstule atšifrēta, bet daļa tās teksta nebija šifrēta.';
$messages['signerror'] = 'Parakstīšana neizdevās.';
$messages['signnokey'] = 'Parakstīšana neizdevās. Privātā atslēga nav atrasta.';
$messages['signbadpass'] = 'Parakstīšana neizdevās. Nepareiza parole.';
$messages['signnopass'] = 'Parakstīšana neizdevās. Nepieciešama atslēgas parole.';
$messages['encrypterror'] = 'Šifrēšana neizdevās.';
$messages['encryptnokey'] = 'Šifrēšana neizdevās. Adresei $email netika atrasta publiskā atslēga.';
$messages['encryptnoprivkey'] = 'Šifrēšana neizdevās. Privātā atslēga nav atrasta.';
$messages['nokeysfound'] = 'Nav atrasta neviena atslēga';
$messages['keynotfound'] = 'Atslēga netika atrasta!';
$messages['keyopenerror'] = 'Neizdevās iegūt informāciju par atslēgu! Notikusi iekšēja kļūda.';
$messages['keylisterror'] = 'Neizdevās parādīt atslēgu sarakstu! Notikusi iekšēja kļūda.';
$messages['keysimportfailed'] = 'Neizdevās importēt atslēgu(-as)! Notikusi iekšēja kļūda.';
$messages['keysimportsuccess'] = 'Atslēga(-s) veiksmīgi importēta(-s). Importētas: $new, nemainītas: $old.';
$messages['keyremoving'] = 'Dzēš atslēgu(-as)...';
$messages['keyremoveconfirm'] = 'Vai tiešām vēlaties dzēst atlasīto(-ās) atslēgu(-as)?';
$messages['keyremovesuccess'] = 'Atslēga(-s) veiksmīgi izdzēsta(-s)';
$messages['keyremoveerror'] = 'Neizdevās izdzēst atlasīto(-ās) atslēgu(-as).';
$messages['keyimporttext'] = 'Jūs varat importēt privātās un publiskās atslēgas vai atsaukšanas parakstus ASCII-Armor formātā.';
$messages['keyimportsearchtext'] = 'Publiskās atslēgas var meklēt pēc atslēgas identifikatora, lietotājvārda vai e-pasta adreses un pēc tam tās uzreiz importēt.';
$messages['keystoragenotice'] = 'Visas publiskās un privātās atslēgas tiek glabātas serverī.';
$messages['formerror'] = 'Lūdzu, aizpildiet veidlapu. Visi lauki ir obligāti!';
$messages['passwordsdiffer'] = 'Paroles nesakrīt!';
$messages['keygenerateerror'] = 'Neizdevās ģenerēt atslēgu pāri';
$messages['keygeneratesuccess'] = 'Atslēgu pāris veiksmīgi ģenerēts un importēts.';
$messages['keygennosupport'] = 'Jūsu pārlūks neatbalsta kriptogrāfiju. Nevar ģenerēt atslēgu pāri!';
$messages['noidentselected'] = 'Atslēgai jāizvēlas vismaz viena identitāte!';
$messages['nonameident'] = 'Identitātei jābūt norādītam lietotāja vārdam!';
$labels['newkeysize'] = 'Atslēgas garums';
$labels['key2048'] = '2048 biti – noklusējums';
$labels['key4096'] = '4096 biti – drošāka';
