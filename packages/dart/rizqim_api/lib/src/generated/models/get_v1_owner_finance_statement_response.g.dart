// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_finance_statement_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerFinanceStatementResponse _$GetV1OwnerFinanceStatementResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerFinanceStatementResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data107.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerFinanceStatementResponseToJson(
  GetV1OwnerFinanceStatementResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
