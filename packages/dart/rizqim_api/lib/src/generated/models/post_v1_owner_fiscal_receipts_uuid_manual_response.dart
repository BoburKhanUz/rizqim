// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data192.dart';

part 'post_v1_owner_fiscal_receipts_uuid_manual_response.g.dart';

@JsonSerializable()
class PostV1OwnerFiscalReceiptsUuidManualResponse {
  const PostV1OwnerFiscalReceiptsUuidManualResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerFiscalReceiptsUuidManualResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerFiscalReceiptsUuidManualResponseFromJson(json);

  final bool success;
  final String message;
  final Data192 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerFiscalReceiptsUuidManualResponseToJson(this);
}
