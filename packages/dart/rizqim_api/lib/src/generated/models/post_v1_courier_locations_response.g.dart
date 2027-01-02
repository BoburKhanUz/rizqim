// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_courier_locations_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1CourierLocationsResponse _$PostV1CourierLocationsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1CourierLocationsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data40.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1CourierLocationsResponseToJson(
  PostV1CourierLocationsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
