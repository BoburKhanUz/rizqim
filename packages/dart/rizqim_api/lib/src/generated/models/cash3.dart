// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'cash3.g.dart';

@JsonSerializable()
class Cash3 {
  const Cash3({this.enabled, this.merchantId, this.serviceId, this.secretKey});

  factory Cash3.fromJson(Map<String, Object?> json) => _$Cash3FromJson(json);

  final bool? enabled;
  @JsonKey(name: 'merchant_id')
  final String? merchantId;
  @JsonKey(name: 'service_id')
  final String? serviceId;
  @JsonKey(name: 'secret_key')
  final String? secretKey;

  Map<String, Object?> toJson() => _$Cash3ToJson(this);
}
