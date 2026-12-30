// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_pos_kitchen_tickets_silent_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PosKitchenTicketsSilentResponse
_$GetV1PosKitchenTicketsSilentResponseFromJson(Map<String, dynamic> json) =>
    GetV1PosKitchenTicketsSilentResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data444.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1PosKitchenTicketsSilentResponseToJson(
  GetV1PosKitchenTicketsSilentResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
