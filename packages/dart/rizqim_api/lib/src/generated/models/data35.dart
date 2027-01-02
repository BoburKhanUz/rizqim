// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries.dart';

part 'data35.g.dart';

@JsonSerializable()
class Data35 {
  const Data35({
    required this.balance,
    required this.held,
    required this.limit,
    required this.maxPayout,
    required this.entries,
    required this.nextCursor,
  });

  factory Data35.fromJson(Map<String, Object?> json) => _$Data35FromJson(json);

  final String balance;
  final String held;
  final String limit;
  @JsonKey(name: 'max_payout')
  final String maxPayout;
  final List<Entries> entries;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data35ToJson(this);
}
