// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_marketing_link_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerMarketingLinkResponse _$GetV1OwnerMarketingLinkResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerMarketingLinkResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data148.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerMarketingLinkResponseToJson(
  GetV1OwnerMarketingLinkResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
