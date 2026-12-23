// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_movements_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockMovementsResponse _$GetV1OwnerStockMovementsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockMovementsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data271.fromJson(json['data'] as Map<String, dynamic>),
  meta: Meta4.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockMovementsResponseToJson(
  GetV1OwnerStockMovementsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
  'meta': instance.meta,
};
