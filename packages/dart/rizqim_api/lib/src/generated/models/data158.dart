// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data158.g.dart';

@JsonSerializable()
class Data158 {
  const Data158({required this.topupUuid, required this.paymentUrl});

  factory Data158.fromJson(Map<String, Object?> json) =>
      _$Data158FromJson(json);

  @JsonKey(name: 'topup_uuid')
  final String topupUuid;
  @JsonKey(name: 'payment_url')
  final String paymentUrl;

  Map<String, Object?> toJson() => _$Data158ToJson(this);
}
