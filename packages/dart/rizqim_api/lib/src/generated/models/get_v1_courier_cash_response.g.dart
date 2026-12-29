// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_courier_cash_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1CourierCashResponse _$GetV1CourierCashResponseFromJson(
  Map<String, dynamic> json,
) => GetV1CourierCashResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data16.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1CourierCashResponseToJson(
  GetV1CourierCashResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
