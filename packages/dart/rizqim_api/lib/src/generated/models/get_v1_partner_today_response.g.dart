// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_partner_today_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PartnerTodayResponse _$GetV1PartnerTodayResponseFromJson(
  Map<String, dynamic> json,
) => GetV1PartnerTodayResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data366.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1PartnerTodayResponseToJson(
  GetV1PartnerTodayResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
