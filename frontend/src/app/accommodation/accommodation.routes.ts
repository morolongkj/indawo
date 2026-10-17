import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';
export const ACCOMMODATION_ROUTES:Routes=[{path:'',canMatch:[moduleGuard('accommodation'),permissionGuard('accommodation.view')],title:'Accommodation · Indawo',loadComponent:()=>import('./accommodation.page').then(m=>m.AccommodationPage)}];
