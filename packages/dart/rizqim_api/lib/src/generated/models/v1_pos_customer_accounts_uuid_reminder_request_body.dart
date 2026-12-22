// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_pos_customer_accounts_uuid_reminder_request_body.g.dart';

@JsonSerializable()
class V1PosCustomerAccountsUuidReminderRequestBody {
  const V1PosCustomerAccountsUuidReminderRequestBody({this.branchId});

  factory V1PosCustomerAccountsUuidReminderRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosCustomerAccountsUuidReminderRequestBodyFromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;

  Map<String, Object?> toJson() =>
      _$V1PosCustomerAccountsUuidReminderRequestBodyToJson(this);
}
