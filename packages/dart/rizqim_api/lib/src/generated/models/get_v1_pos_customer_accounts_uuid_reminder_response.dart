// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data359.dart';

part 'get_v1_pos_customer_accounts_uuid_reminder_response.g.dart';

@JsonSerializable()
class GetV1PosCustomerAccountsUuidReminderResponse {
  const GetV1PosCustomerAccountsUuidReminderResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1PosCustomerAccountsUuidReminderResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1PosCustomerAccountsUuidReminderResponseFromJson(json);

  final bool success;
  final String message;
  final Data359 data;

  Map<String, Object?> toJson() =>
      _$GetV1PosCustomerAccountsUuidReminderResponseToJson(this);
}
