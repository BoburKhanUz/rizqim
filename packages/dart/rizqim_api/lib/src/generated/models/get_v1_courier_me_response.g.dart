// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_courier_me_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1CourierMeResponse _$GetV1CourierMeResponseFromJson(
  Map<String, dynamic> json,
) => GetV1CourierMeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data21.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1CourierMeResponseToJson(
  GetV1CourierMeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
