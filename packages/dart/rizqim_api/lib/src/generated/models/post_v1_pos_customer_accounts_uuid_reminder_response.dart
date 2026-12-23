// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data360.dart';

part 'post_v1_pos_customer_accounts_uuid_reminder_response.g.dart';

@JsonSerializable()
class PostV1PosCustomerAccountsUuidReminderResponse {
  const PostV1PosCustomerAccountsUuidReminderResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosCustomerAccountsUuidReminderResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosCustomerAccountsUuidReminderResponseFromJson(json);

  final bool success;
  final String message;
  final Data360 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosCustomerAccountsUuidReminderResponseToJson(this);
}
