// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_menu_imports_id_apply_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerMenuImportsIdApplyRequestBody
_$V1OwnerMenuImportsIdApplyRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerMenuImportsIdApplyRequestBody(
      items: (json['items'] as List<dynamic>)
          .map((e) => Items16.fromJson(e as Map<String, dynamic>))
          .toList(),
      prices: (json['prices'] as List<dynamic>)
          .map((e) => Prices5.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$V1OwnerMenuImportsIdApplyRequestBodyToJson(
  V1OwnerMenuImportsIdApplyRequestBody instance,
) => <String, dynamic>{'items': instance.items, 'prices': instance.prices};
