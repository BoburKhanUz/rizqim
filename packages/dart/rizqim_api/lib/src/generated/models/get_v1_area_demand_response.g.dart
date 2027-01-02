// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_area_demand_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AreaDemandResponse _$GetV1AreaDemandResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AreaDemandResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data21.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AreaDemandResponseToJson(
  GetV1AreaDemandResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
