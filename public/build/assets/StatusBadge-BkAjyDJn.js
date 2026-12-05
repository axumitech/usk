<<<<<<< HEAD:public/build/assets/StatusBadge-DorROM6t.js
<<<<<<<< HEAD:public/build/assets/StatusBadge-CacWFEsy.js
import{c as i,j as d}from"./app-xNpWuuRd.js";import{T as a}from"./triangle-alert-DHikRFPg.js";import{A as b}from"./archive-DheSgHaQ.js";import{S as u}from"./send-CrpNkjs-.js";import{X as o}from"./x-BqdQfwwL.js";import{C as n}from"./check-DQEMzmSx.js";/**
========
import{c as i,j as d}from"./app-Cd2V5ROG.js";import{T as a}from"./triangle-alert-IT8t7QFF.js";import{A as b}from"./archive-nGn6P_q-.js";import{S as u}from"./send-j5HBx2sg.js";import{X as o}from"./x-BB0Ko0_T.js";import{C as n}from"./check-DwFpZfYu.js";/**
>>>>>>>> 7324489e5ffa0d13dca578d0c0cb05771a2ead41:public/build/assets/StatusBadge-DorROM6t.js
=======
import{c as i,j as d}from"./app-DLYP86pS.js";import{T as a}from"./triangle-alert-D9hOYdIV.js";import{A as b}from"./archive-CIKnR7dj.js";import{S as u}from"./send-CUnTb0Tt.js";import{X as o}from"./x-BCMjXUTl.js";import{C as n}from"./check-Btz94iQs.js";/**
>>>>>>> ccc9e4a7934b7270bd6737b6b1c8885dd103dee2:public/build/assets/StatusBadge-BkAjyDJn.js
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const f=[["path",{d:"M10.1 2.182a10 10 0 0 1 3.8 0",key:"5ilxe3"}],["path",{d:"M13.9 21.818a10 10 0 0 1-3.8 0",key:"11zvb9"}],["path",{d:"M17.609 3.721a10 10 0 0 1 2.69 2.7",key:"1iw5b2"}],["path",{d:"M2.182 13.9a10 10 0 0 1 0-3.8",key:"c0bmvh"}],["path",{d:"M20.279 17.609a10 10 0 0 1-2.7 2.69",key:"1ruxm7"}],["path",{d:"M21.818 10.1a10 10 0 0 1 0 3.8",key:"qkgqxc"}],["path",{d:"M3.721 6.391a10 10 0 0 1 2.7-2.69",key:"1mcia2"}],["path",{d:"M6.391 20.279a10 10 0 0 1-2.69-2.7",key:"1fvljs"}]],t=i("CircleDashed",f);/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const v=[["circle",{cx:"12",cy:"12",r:"10",key:"1mglay"}],["polyline",{points:"12 6 12 12 16 14",key:"68esgv"}]],l=i("Clock",v);/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const g=[["path",{d:"M12.5 22H18a2 2 0 0 0 2-2V7l-5-5H6a2 2 0 0 0-2 2v9.5",key:"1couwa"}],["path",{d:"M14 2v4a2 2 0 0 0 2 2h4",key:"tnqrlb"}],["path",{d:"M13.378 15.626a1 1 0 1 0-3.004-3.004l-5.01 5.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z",key:"1y4qbx"}]],p=i("FilePen",g),y={active:{label:"Actif",tone:"success",icon:n},inactive:{label:"Inactif",tone:"neutral",icon:t},disabled:{label:"Désactivé",tone:"neutral",icon:t},pending:{label:"En attente",tone:"warning",icon:l},pending_confirmation:{label:"À confirmer",tone:"warning",icon:l},to_process:{label:"À traiter",tone:"warning",icon:a},confirmed:{label:"Confirmée",tone:"success",icon:n},admitted:{label:"Admis",tone:"success",icon:n},approved:{label:"Approuvé",tone:"success",icon:n},validated:{label:"Validé",tone:"success",icon:n},accepted:{label:"Accepté",tone:"success",icon:n},cleared:{label:"Solde réglé",tone:"success",icon:n},refused:{label:"Refusé",tone:"danger",icon:o},rejected:{label:"Refusé",tone:"danger",icon:o},cancelled:{label:"Annulé",tone:"neutral",icon:o},abandoned:{label:"Abandonné",tone:"neutral",icon:o},overdue:{label:"Échéance dépassée",tone:"danger",icon:a},correction_required:{label:"Correction requise",tone:"danger",icon:a},submitted:{label:"Soumis",tone:"info",icon:u},under_review:{label:"En vérification",tone:"info",icon:l},prepared:{label:"Préparé",tone:"info",icon:p},open:{label:"Ouvert",tone:"brand",icon:t},draft:{label:"Brouillon",tone:"neutral",icon:p},published:{label:"Publié",tone:"success",icon:u},closed:{label:"Clôturé",tone:"neutral",icon:b},archived:{label:"Archivé",tone:"neutral",icon:b},partial:{label:"Paiement partiel",tone:"warning",icon:l},unpaid:{label:"Non réglé",tone:"danger",icon:a}};function j({status:c,label:m,tone:h}){const e=c?y[c]:void 0,r=e==null?void 0:e.icon,s=h??(e==null?void 0:e.tone)??"neutral";return d.jsxs("span",{className:`ds-badge${s==="neutral"?"":` ds-badge--${s}`}`,children:[r&&d.jsx(r,{"aria-hidden":"true"}),m??(e==null?void 0:e.label)??c]})}export{j as S};
