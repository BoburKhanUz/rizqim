// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_fiscal_ofd_marketplace_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerFiscalOfdMarketplaceResponse
_$GetV1OwnerFiscalOfdMarketplaceResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerFiscalOfdMarketplaceResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data114.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerFiscalOfdMarketplaceResponseToJson(
  GetV1OwnerFiscalOfdMarketplaceResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
