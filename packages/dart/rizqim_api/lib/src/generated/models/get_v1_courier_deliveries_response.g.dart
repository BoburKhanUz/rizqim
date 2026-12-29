// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_courier_deliveries_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1CourierDeliveriesResponse _$GetV1CourierDeliveriesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1CourierDeliveriesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data17.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1CourierDeliveriesResponseToJson(
  GetV1CourierDeliveriesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
