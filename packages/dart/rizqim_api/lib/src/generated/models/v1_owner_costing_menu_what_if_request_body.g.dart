// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_costing_menu_what_if_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerCostingMenuWhatIfRequestBody
_$V1OwnerCostingMenuWhatIfRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerCostingMenuWhatIfRequestBody(
      prices: (json['prices'] as List<dynamic>)
          .map((e) => Prices4.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$V1OwnerCostingMenuWhatIfRequestBodyToJson(
  V1OwnerCostingMenuWhatIfRequestBody instance,
) => <String, dynamic>{'prices': instance.prices};
