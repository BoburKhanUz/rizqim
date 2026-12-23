// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_purchases_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockPurchasesResponse _$GetV1OwnerStockPurchasesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockPurchasesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data273.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockPurchasesResponseToJson(
  GetV1OwnerStockPurchasesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
