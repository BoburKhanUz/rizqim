// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_client_errors_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1ClientErrorsRequestBody _$V1ClientErrorsRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1ClientErrorsRequestBody(
  reports: (json['reports'] as List<dynamic>)
      .map((e) => Reports.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$V1ClientErrorsRequestBodyToJson(
  V1ClientErrorsRequestBody instance,
) => <String, dynamic>{'reports': instance.reports};
