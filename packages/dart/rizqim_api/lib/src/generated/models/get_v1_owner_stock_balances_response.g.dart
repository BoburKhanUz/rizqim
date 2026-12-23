// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_balances_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockBalancesResponse _$GetV1OwnerStockBalancesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockBalancesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data260.fromJson(json['data'] as Map<String, dynamic>),
  meta: Meta2.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockBalancesResponseToJson(
  GetV1OwnerStockBalancesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
  'meta': instance.meta,
};
