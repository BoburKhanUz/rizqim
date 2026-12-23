// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_stock_thresholds_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerStockThresholdsRequestBody _$V1OwnerStockThresholdsRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerStockThresholdsRequestBody(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items11.fromJson(e as Map<String, dynamic>))
      .toList(),
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$V1OwnerStockThresholdsRequestBodyToJson(
  V1OwnerStockThresholdsRequestBody instance,
) => <String, dynamic>{'branch_id': instance.branchId, 'items': instance.items};
