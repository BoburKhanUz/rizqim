// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data107.dart';

part 'get_v1_owner_finance_statement_response.g.dart';

@JsonSerializable()
class GetV1OwnerFinanceStatementResponse {
  const GetV1OwnerFinanceStatementResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerFinanceStatementResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerFinanceStatementResponseFromJson(json);

  final bool success;
  final String message;
  final Data107 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerFinanceStatementResponseToJson(this);
}
