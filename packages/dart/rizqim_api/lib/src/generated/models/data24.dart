// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data24.g.dart';

@JsonSerializable()
class Data24 {
  const Data24({
    required this.state,
    this.claimToken,
    this.openedMonth,
    this.expiresIn,
  });

  factory Data24.fromJson(Map<String, Object?> json) => _$Data24FromJson(json);

  final String state;
  @JsonKey(name: 'claim_token')
  final String? claimToken;
  @JsonKey(name: 'opened_month')
  final String? openedMonth;
  @JsonKey(name: 'expires_in')
  final int? expiresIn;

  Map<String, Object?> toJson() => _$Data24ToJson(this);
}
