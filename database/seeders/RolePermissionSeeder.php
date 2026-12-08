<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Buat permissions
        $permissions = [
            ['name' => 'view_master_satuan', 'description' => 'View Master Satuan'],
            ['name' => 'create_master_satuan', 'description' => 'Create Master Satuan'],
            ['name' => 'edit_master_satuan', 'description' => 'Edit Master Satuan'],
            ['name' => 'delete_master_satuan', 'description' => 'Delete Master Satuan'],

            ['name' => 'view_master_barang', 'description' => 'View Master Barang'],
            ['name' => 'create_master_barang', 'description' => 'Create Master Barang'],
            ['name' => 'edit_master_barang', 'description' => 'Edit Master Barang'],
            ['name' => 'delete_master_barang', 'description' => 'Delete Master Barang'],

            ['name' => 'view_resep', 'description' => 'View Resep'],
            ['name' => 'create_resep', 'description' => 'Create Resep'],
            ['name' => 'edit_resep', 'description' => 'Edit Resep'],
            ['name' => 'delete_resep', 'description' => 'Delete Resep'],

            ['name' => 'view_produksi', 'description' => 'View Produksi'],
            ['name' => 'create_produksi', 'description' => 'Create Produksi'],
            ['name' => 'edit_produksi', 'description' => 'Edit Produksi'],
            ['name' => 'delete_produksi', 'description' => 'Delete Produksi'],
            ['name' => 'view_job_costing', 'description' => 'View Job Costing'],
            ['name' => 'create_job_costing', 'description' => 'Create Job Costing'],
            ['name' => 'update_job_costing', 'description' => 'Update Job Costing'],
            ['name' => 'delete_job_costing', 'description' => 'Delete Job Costing'],

            ['name' => 'export_excel', 'description' => 'Export Excel'],
            ['name' => 'manage_users', 'description' => 'Manage Users'],

            ['name' => 'view_purchase_requisition', 'description' => 'View Permintaan Barang'],
            ['name' => 'view_purchase_requisition_own', 'description' => 'View Own Permintaan Barang'],
            ['name' => 'view_purchase_requisition_all', 'description' => 'View All Permintaan Barang'],
            ['name' => 'create_purchase_requisition', 'description' => 'Create Permintaan Barang'],
            ['name' => 'edit_purchase_requisition', 'description' => 'Edit Permintaan Barang'],
            ['name' => 'approve_purchase_requisition', 'description' => 'Approve Permintaan Barang'],
            ['name' => 'reject_purchase_requisition', 'description' => 'Reject Permintaan Barang'],
            ['name' => 'view_purchase_requisition_log', 'description' => 'View Log Permintaan Barang'],
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission['name']], $permission);
        }

        // Buat roles
        $roles = [
            ['name' => 'superadmin', 'description' => 'Super Administrator'],
            ['name' => 'owner', 'description' => 'Owner'],
            ['name' => 'staff', 'description' => 'Staff'],
            ['name' => 'kitchen', 'description' => 'Kitchen Staff'],
            ['name' => 'spv', 'description' => 'Supervisor'],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role['name']], $role);
        }

        // Assign permissions to roles
        $superadmin = Role::where('name', 'superadmin')->first();
        $owner = Role::where('name', 'owner')->first();
        $staff = Role::where('name', 'staff')->first();
        $kitchen = Role::where('name', 'kitchen')->first();
        $spv = Role::where('name', 'spv')->first();

        // Superadmin gets all permissions
        $superadmin->permissions()->syncWithoutDetaching(Permission::all());

        // Owner gets most permissions except user management
        $ownerPermissions = Permission::whereNotIn('name', [
            'manage_users', 'view_job_costing', 'create_job_costing', 'update_job_costing', 'delete_job_costing',
        ])->get();
        $owner->permissions()->syncWithoutDetaching($ownerPermissions);

        // Staff permissions
        $staffPermissions = Permission::whereIn('name', [
            'view_master_satuan', 'view_master_barang', 'create_master_barang', 'edit_master_barang',
            'view_resep', 'create_resep', 'edit_resep',
            'view_produksi', 'create_produksi', 'edit_produksi',
            'view_purchase_requisition', 'view_purchase_requisition_own', 'create_purchase_requisition',
        ])->get();
        $staff->permissions()->syncWithoutDetaching($staffPermissions);

        // Kitchen permissions
        $kitchenPermissions = Permission::whereIn('name', [
            'view_resep', 'view_produksi', 'create_produksi', 'edit_produksi',
        ])->get();
        $kitchen->permissions()->syncWithoutDetaching($kitchenPermissions);

        // SPV can review and approve submitted purchase requisitions.
        $spvPermissions = Permission::whereIn('name', [
            'view_purchase_requisition', 'view_purchase_requisition_all', 'approve_purchase_requisition', 'reject_purchase_requisition',
        ])->get();
        $spv->permissions()->syncWithoutDetaching($spvPermissions);
    }
}
