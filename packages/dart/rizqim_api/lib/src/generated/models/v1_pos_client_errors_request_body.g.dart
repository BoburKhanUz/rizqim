// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_client_errors_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosClientErrorsRequestBody _$V1PosClientErrorsRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1PosClientErrorsRequestBody(
  reports: (json['reports'] as List<dynamic>)
      .map((e) => Reports2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$V1PosClientErrorsRequestBodyToJson(
  V1PosClientErrorsRequestBody instance,
) => <String, dynamic>{'reports': instance.reports};
