// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_costing_recipes_copy_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerCostingRecipesCopyRequestBody
_$V1OwnerCostingRecipesCopyRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerCostingRecipesCopyRequestBody(
      from: From.fromJson(json['from'] as Map<String, dynamic>),
      to: (json['to'] as List<dynamic>)
          .map((e) => To.fromJson(e as Map<String, dynamic>))
          .toList(),
      replace: json['replace'] as bool?,
    );

Map<String, dynamic> _$V1OwnerCostingRecipesCopyRequestBodyToJson(
  V1OwnerCostingRecipesCopyRequestBody instance,
) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'replace': instance.replace,
};
