// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_stock_imports_id_apply_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerStockImportsIdApplyRequestBody
_$V1OwnerStockImportsIdApplyRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerStockImportsIdApplyRequestBody(
      lines: (json['lines'] as List<dynamic>)
          .map((e) => Lines35.fromJson(e as Map<String, dynamic>))
          .toList(),
      paper: json['paper'] == null
          ? null
          : Paper5.fromJson(json['paper'] as Map<String, dynamic>),
      seenJumps: (json['seen_jumps'] as List<dynamic>?)
          ?.map((e) => e as String)
          .toList(),
      seenSameAs: json['seen_same_as'] as String?,
    );

Map<String, dynamic> _$V1OwnerStockImportsIdApplyRequestBodyToJson(
  V1OwnerStockImportsIdApplyRequestBody instance,
) => <String, dynamic>{
  'paper': instance.paper,
  'lines': instance.lines,
  'seen_jumps': instance.seenJumps,
  'seen_same_as': instance.seenSameAs,
};
