// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_dispatch_couriers_live_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1DispatchCouriersLiveResponse _$GetV1DispatchCouriersLiveResponseFromJson(
  Map<String, dynamic> json,
) => GetV1DispatchCouriersLiveResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: (json['data'] as List<dynamic>)
      .map((e) => Data42.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$GetV1DispatchCouriersLiveResponseToJson(
  GetV1DispatchCouriersLiveResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
