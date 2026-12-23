// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_stock_counts_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerStockCountsRequestBody _$V1OwnerStockCountsRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerStockCountsRequestBody(
  branchId: (json['branch_id'] as num?)?.toInt(),
  idempotencyKey: json['idempotency_key'] as String?,
  note: json['note'] as String?,
);

Map<String, dynamic> _$V1OwnerStockCountsRequestBodyToJson(
  V1OwnerStockCountsRequestBody instance,
) => <String, dynamic>{
  'branch_id': instance.branchId,
  'idempotency_key': instance.idempotencyKey,
  'note': instance.note,
};
