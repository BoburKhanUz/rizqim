// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refund2.g.dart';

@JsonSerializable()
class Refund2 {
  const Refund2({required this.refundBy, required this.returned});

  factory Refund2.fromJson(Map<String, Object?> json) =>
      _$Refund2FromJson(json);

  @JsonKey(name: 'refund_by')
  final String refundBy;
  final bool returned;

  Map<String, Object?> toJson() => _$Refund2ToJson(this);
}
