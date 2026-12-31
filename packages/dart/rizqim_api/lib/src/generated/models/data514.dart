// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'outstanding2.dart';

part 'data514.g.dart';

@JsonSerializable()
class Data514 {
  const Data514({
    required this.received,
    required this.paidOut,
    required this.prepaidUndelivered,
    required this.outstanding,
  });

  factory Data514.fromJson(Map<String, Object?> json) =>
      _$Data514FromJson(json);

  final String received;
  @JsonKey(name: 'paid_out')
  final String paidOut;
  @JsonKey(name: 'prepaid_undelivered')
  final String prepaidUndelivered;
  final List<Outstanding2> outstanding;

  Map<String, Object?> toJson() => _$Data514ToJson(this);
}
