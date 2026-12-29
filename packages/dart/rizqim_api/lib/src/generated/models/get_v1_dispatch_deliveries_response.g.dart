// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_dispatch_deliveries_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1DispatchDeliveriesResponse _$GetV1DispatchDeliveriesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1DispatchDeliveriesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data44.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1DispatchDeliveriesResponseToJson(
  GetV1DispatchDeliveriesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
