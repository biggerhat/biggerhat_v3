<?php

namespace App\Enums;

use App\Attributes\PermissionGroup;
use App\Interfaces\HasDefaultEnumMethods;
use App\Traits\UsesEnumLabels;
use App\Traits\UsesEnumSelectOptions;
use ReflectionEnum;

enum PermissionEnum: string implements HasDefaultEnumMethods
{
    use UsesEnumLabels;
    use UsesEnumSelectOptions;

    #[PermissionGroup(PermissionGroupEnum::User)]
    case ViewUser = 'view_user';
    #[PermissionGroup(PermissionGroupEnum::User)]
    case EditUser = 'edit_user';
    #[PermissionGroup(PermissionGroupEnum::User)]
    case DeleteUser = 'delete_user';

    #[PermissionGroup(PermissionGroupEnum::Role)]
    case ViewRole = 'view_role';
    #[PermissionGroup(PermissionGroupEnum::Role)]
    case AddRole = 'add_role';
    #[PermissionGroup(PermissionGroupEnum::Role)]
    case EditRole = 'edit_role';
    #[PermissionGroup(PermissionGroupEnum::Role)]
    case DeleteRole = 'delete_role';

    #[PermissionGroup(PermissionGroupEnum::Blog)]
    case CreatePosts = 'create_posts';
    #[PermissionGroup(PermissionGroupEnum::Blog)]
    case EditPosts = 'edit_posts';
    #[PermissionGroup(PermissionGroupEnum::Blog)]
    case PublishPosts = 'publish_posts';
    #[PermissionGroup(PermissionGroupEnum::Blog)]
    case DeletePosts = 'delete_posts';
    #[PermissionGroup(PermissionGroupEnum::Blog)]
    case ManageAllPosts = 'manage_all_posts';

    #[PermissionGroup(PermissionGroupEnum::News)]
    case ManageNews = 'manage_news';

    /** Read battle reports that writers ask to make public, and approve or turn them down. */
    #[PermissionGroup(PermissionGroupEnum::BattleReport)]
    case ApproveBattleReports = 'approve_battle_reports';

    #[PermissionGroup(PermissionGroupEnum::Keyword)]
    case ViewKeyword = 'view_keyword';
    #[PermissionGroup(PermissionGroupEnum::Keyword)]
    case EditKeyword = 'edit_keyword';
    #[PermissionGroup(PermissionGroupEnum::Keyword)]
    case DeleteKeyword = 'delete_keyword';

    #[PermissionGroup(PermissionGroupEnum::Characteristic)]
    case ViewCharacteristic = 'view_characteristic';
    #[PermissionGroup(PermissionGroupEnum::Characteristic)]
    case EditCharacteristic = 'edit_characteristic';
    #[PermissionGroup(PermissionGroupEnum::Characteristic)]
    case DeleteCharacteristic = 'delete_characteristic';

    #[PermissionGroup(PermissionGroupEnum::Character)]
    case ViewCharacter = 'view_character';
    #[PermissionGroup(PermissionGroupEnum::Character)]
    case EditCharacter = 'edit_character';
    #[PermissionGroup(PermissionGroupEnum::Character)]
    case DeleteCharacter = 'delete_character';

    #[PermissionGroup(PermissionGroupEnum::Action)]
    case ViewAction = 'view_action';
    #[PermissionGroup(PermissionGroupEnum::Action)]
    case EditAction = 'edit_action';
    #[PermissionGroup(PermissionGroupEnum::Action)]
    case DeleteAction = 'delete_action';

    #[PermissionGroup(PermissionGroupEnum::Ability)]
    case ViewAbility = 'view_ability';
    #[PermissionGroup(PermissionGroupEnum::Ability)]
    case EditAbility = 'edit_ability';
    #[PermissionGroup(PermissionGroupEnum::Ability)]
    case DeleteAbility = 'delete_ability';

    #[PermissionGroup(PermissionGroupEnum::Trigger)]
    case ViewTrigger = 'view_trigger';
    #[PermissionGroup(PermissionGroupEnum::Trigger)]
    case EditTrigger = 'edit_trigger';
    #[PermissionGroup(PermissionGroupEnum::Trigger)]
    case DeleteTrigger = 'delete_trigger';

    #[PermissionGroup(PermissionGroupEnum::Miniature)]
    case ViewMiniature = 'view_miniature';
    #[PermissionGroup(PermissionGroupEnum::Miniature)]
    case EditMiniature = 'edit_miniature';
    #[PermissionGroup(PermissionGroupEnum::Miniature)]
    case DeleteMiniature = 'delete_miniature';

    #[PermissionGroup(PermissionGroupEnum::Upgrade)]
    case ViewUpgrade = 'view_upgrade';
    #[PermissionGroup(PermissionGroupEnum::Upgrade)]
    case EditUpgrade = 'edit_upgrade';
    #[PermissionGroup(PermissionGroupEnum::Upgrade)]
    case DeleteUpgrade = 'delete_upgrade';

    #[PermissionGroup(PermissionGroupEnum::Crew)]
    case ViewCrew = 'view_crew';
    #[PermissionGroup(PermissionGroupEnum::Crew)]
    case EditCrew = 'edit_crew';
    #[PermissionGroup(PermissionGroupEnum::Crew)]
    case DeleteCrew = 'delete_crew';

    #[PermissionGroup(PermissionGroupEnum::Token)]
    case ViewToken = 'view_token';
    #[PermissionGroup(PermissionGroupEnum::Token)]
    case EditToken = 'edit_token';
    #[PermissionGroup(PermissionGroupEnum::Token)]
    case DeleteToken = 'delete_token';

    #[PermissionGroup(PermissionGroupEnum::Marker)]
    case ViewMarker = 'view_marker';
    #[PermissionGroup(PermissionGroupEnum::Marker)]
    case EditMarker = 'edit_marker';
    #[PermissionGroup(PermissionGroupEnum::Marker)]
    case DeleteMarker = 'delete_marker';

    #[PermissionGroup(PermissionGroupEnum::Scheme)]
    case ViewScheme = 'view_scheme';
    #[PermissionGroup(PermissionGroupEnum::Scheme)]
    case EditScheme = 'edit_scheme';
    #[PermissionGroup(PermissionGroupEnum::Scheme)]
    case DeleteScheme = 'delete_scheme';

    #[PermissionGroup(PermissionGroupEnum::Strategy)]
    case ViewStrategy = 'view_strategy';
    #[PermissionGroup(PermissionGroupEnum::Strategy)]
    case EditStrategy = 'edit_strategy';
    #[PermissionGroup(PermissionGroupEnum::Strategy)]
    case DeleteStrategy = 'delete_strategy';

    #[PermissionGroup(PermissionGroupEnum::Package)]
    case ViewPackage = 'view_package';
    #[PermissionGroup(PermissionGroupEnum::Package)]
    case EditPackage = 'edit_package';
    #[PermissionGroup(PermissionGroupEnum::Package)]
    case DeletePackage = 'delete_package';

    #[PermissionGroup(PermissionGroupEnum::Lore)]
    case ViewLore = 'view_lore';
    #[PermissionGroup(PermissionGroupEnum::Lore)]
    case EditLore = 'edit_lore';
    #[PermissionGroup(PermissionGroupEnum::Lore)]
    case DeleteLore = 'delete_lore';

    #[PermissionGroup(PermissionGroupEnum::Blueprint)]
    case ViewBlueprint = 'view_blueprint';
    #[PermissionGroup(PermissionGroupEnum::Blueprint)]
    case EditBlueprint = 'edit_blueprint';
    #[PermissionGroup(PermissionGroupEnum::Blueprint)]
    case DeleteBlueprint = 'delete_blueprint';

    #[PermissionGroup(PermissionGroupEnum::Channel)]
    case ViewChannel = 'view_channel';
    #[PermissionGroup(PermissionGroupEnum::Channel)]
    case EditChannel = 'edit_channel';
    #[PermissionGroup(PermissionGroupEnum::Channel)]
    case DeleteChannel = 'delete_channel';
    #[PermissionGroup(PermissionGroupEnum::Channel)]
    case ManageOwnTransmissions = 'manage_own_transmissions';

    #[PermissionGroup(PermissionGroupEnum::PodLink)]
    case ViewPodLink = 'view_pod_link';
    #[PermissionGroup(PermissionGroupEnum::PodLink)]
    case EditPodLink = 'edit_pod_link';
    #[PermissionGroup(PermissionGroupEnum::PodLink)]
    case DeletePodLink = 'delete_pod_link';

    #[PermissionGroup(PermissionGroupEnum::Tournament)]
    case ManageTournaments = 'manage_tournaments';

    #[PermissionGroup(PermissionGroupEnum::Feedback)]
    case ViewFeedback = 'view_feedback';
    #[PermissionGroup(PermissionGroupEnum::Feedback)]
    case ManageFeedback = 'manage_feedback';

    #[PermissionGroup(PermissionGroupEnum::Tos)]
    case ViewTos = 'view_tos';

    #[PermissionGroup(PermissionGroupEnum::TosAllegiance)]
    case ViewTosAllegiance = 'view_tos_allegiance';
    #[PermissionGroup(PermissionGroupEnum::TosAllegiance)]
    case EditTosAllegiance = 'edit_tos_allegiance';
    #[PermissionGroup(PermissionGroupEnum::TosAllegiance)]
    case DeleteTosAllegiance = 'delete_tos_allegiance';

    #[PermissionGroup(PermissionGroupEnum::TosAllegianceCard)]
    case ViewTosAllegianceCard = 'view_tos_allegiance_card';
    #[PermissionGroup(PermissionGroupEnum::TosAllegianceCard)]
    case EditTosAllegianceCard = 'edit_tos_allegiance_card';
    #[PermissionGroup(PermissionGroupEnum::TosAllegianceCard)]
    case DeleteTosAllegianceCard = 'delete_tos_allegiance_card';

    #[PermissionGroup(PermissionGroupEnum::TosUnit)]
    case ViewTosUnit = 'view_tos_unit';
    #[PermissionGroup(PermissionGroupEnum::TosUnit)]
    case EditTosUnit = 'edit_tos_unit';
    #[PermissionGroup(PermissionGroupEnum::TosUnit)]
    case DeleteTosUnit = 'delete_tos_unit';

    #[PermissionGroup(PermissionGroupEnum::TosSculpt)]
    case ViewTosSculpt = 'view_tos_sculpt';
    #[PermissionGroup(PermissionGroupEnum::TosSculpt)]
    case EditTosSculpt = 'edit_tos_sculpt';
    #[PermissionGroup(PermissionGroupEnum::TosSculpt)]
    case DeleteTosSculpt = 'delete_tos_sculpt';

    #[PermissionGroup(PermissionGroupEnum::TosSpecialUnitRule)]
    case ViewTosSpecialUnitRule = 'view_tos_special_unit_rule';
    #[PermissionGroup(PermissionGroupEnum::TosSpecialUnitRule)]
    case EditTosSpecialUnitRule = 'edit_tos_special_unit_rule';
    #[PermissionGroup(PermissionGroupEnum::TosSpecialUnitRule)]
    case DeleteTosSpecialUnitRule = 'delete_tos_special_unit_rule';

    #[PermissionGroup(PermissionGroupEnum::TosAbility)]
    case ViewTosAbility = 'view_tos_ability';
    #[PermissionGroup(PermissionGroupEnum::TosAbility)]
    case EditTosAbility = 'edit_tos_ability';
    #[PermissionGroup(PermissionGroupEnum::TosAbility)]
    case DeleteTosAbility = 'delete_tos_ability';

    #[PermissionGroup(PermissionGroupEnum::TosAction)]
    case ViewTosAction = 'view_tos_action';
    #[PermissionGroup(PermissionGroupEnum::TosAction)]
    case EditTosAction = 'edit_tos_action';
    #[PermissionGroup(PermissionGroupEnum::TosAction)]
    case DeleteTosAction = 'delete_tos_action';

    #[PermissionGroup(PermissionGroupEnum::TosTrigger)]
    case ViewTosTrigger = 'view_tos_trigger';
    #[PermissionGroup(PermissionGroupEnum::TosTrigger)]
    case EditTosTrigger = 'edit_tos_trigger';
    #[PermissionGroup(PermissionGroupEnum::TosTrigger)]
    case DeleteTosTrigger = 'delete_tos_trigger';

    #[PermissionGroup(PermissionGroupEnum::TosAsset)]
    case ViewTosAsset = 'view_tos_asset';
    #[PermissionGroup(PermissionGroupEnum::TosAsset)]
    case EditTosAsset = 'edit_tos_asset';
    #[PermissionGroup(PermissionGroupEnum::TosAsset)]
    case DeleteTosAsset = 'delete_tos_asset';

    #[PermissionGroup(PermissionGroupEnum::TosStratagem)]
    case ViewTosStratagem = 'view_tos_stratagem';
    #[PermissionGroup(PermissionGroupEnum::TosStratagem)]
    case EditTosStratagem = 'edit_tos_stratagem';
    #[PermissionGroup(PermissionGroupEnum::TosStratagem)]
    case DeleteTosStratagem = 'delete_tos_stratagem';
    #[PermissionGroup(PermissionGroupEnum::TosOperation)]
    case ViewTosOperation = 'view_tos_operation';
    #[PermissionGroup(PermissionGroupEnum::TosOperation)]
    case EditTosOperation = 'edit_tos_operation';
    #[PermissionGroup(PermissionGroupEnum::TosOperation)]
    case DeleteTosOperation = 'delete_tos_operation';
    #[PermissionGroup(PermissionGroupEnum::TosDeployment)]
    case ViewTosDeployment = 'view_tos_deployment';
    #[PermissionGroup(PermissionGroupEnum::TosDeployment)]
    case EditTosDeployment = 'edit_tos_deployment';
    #[PermissionGroup(PermissionGroupEnum::TosDeployment)]
    case DeleteTosDeployment = 'delete_tos_deployment';

    // Pre-release access gate for M4E Campaign Mode. While the
    // `m4e-campaign-mode` feature flag is off, users holding this permission
    // (and super_admin) can still reach the UI for playtesting.
    #[PermissionGroup(PermissionGroupEnum::Campaign)]
    case UseCampaignMode = 'use_campaign_mode';

    // Beta access to the virtual tabletop. While the `experiment-tabletop` feature flag is off, users holding this permission
    // (and super_admin) can still open the tabletop and the game board. Give it to a role, then give the role to the testers.
    #[PermissionGroup(PermissionGroupEnum::Tabletop)]
    case UseTabletopBeta = 'use_tabletop_beta';

    // See and play Beta game content (characters, miniatures, keywords, abilities, actions, triggers, upgrades, tokens, markers marked Beta). Spoiler content
    // is public and needs nothing. Give it to a role, then give the role to the testers. See docs/plans/release-status.md.
    #[PermissionGroup(PermissionGroupEnum::ReleaseStatus)]
    case UseBetaContent = 'use_beta_content';

    // Move content along Beta → Spoiler → Released in admin (one at a time or in bulk). Separate from the edit_* permissions so an editor can
    // prepare Beta content without being able to publish it. Withdrawing a Released item stays super_admin only.
    #[PermissionGroup(PermissionGroupEnum::ReleaseStatus)]
    case ManageReleaseStatus = 'manage_release_status';

    // Broad catalog-admin perms. One trio governs every Index-of-the-Untold
    // catalog table (archetypes, equipment, injuries, advancements, totems,
    // crew-card effects, weekly events, etc.) because the catalogs are small
    // and uniformly maintained — splitting per-entity would 3×13 the perm
    // list with no operational difference. Per-entity splits can land later
    // if curator roles diverge.
    // See every campaign's games per player and remove a game from a campaign (Admin → Campaign games). super_admin has it already.
    #[PermissionGroup(PermissionGroupEnum::Campaign)]
    case ManageCampaignGames = 'manage_campaign_games';

    #[PermissionGroup(PermissionGroupEnum::Campaign)]
    case ViewCampaignCatalog = 'view_campaign_catalog';
    #[PermissionGroup(PermissionGroupEnum::Campaign)]
    case EditCampaignCatalog = 'edit_campaign_catalog';
    #[PermissionGroup(PermissionGroupEnum::Campaign)]
    case DeleteCampaignCatalog = 'delete_campaign_catalog';

    /**
     * @return list<array{name: string, value: string}>
     */
    public static function getPermissionsByGroup(PermissionGroupEnum $targetGroup): array
    {
        $result = [];

        $reflection = new ReflectionEnum(self::class);

        foreach ($reflection->getCases() as $case) {
            foreach ($case->getAttributes(PermissionGroup::class) as $attribute) {
                /** @var PermissionGroup $permissionGroup */
                $permissionGroup = $attribute->newInstance();
                if ($permissionGroup->permissionGroup === $targetGroup) {
                    /** @var PermissionEnum $permission */
                    $permission = $case->getValue();
                    $result[] = ['name' => $permission->label(), 'value' => $permission->value];
                }
            }
        }

        return $result;
    }
}
