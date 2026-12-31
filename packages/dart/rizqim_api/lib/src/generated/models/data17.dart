// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries.dart';

part 'data17.g.dart';

@JsonSerializable()
class Data17 {
  const Data17({
    required this.balance,
    required this.held,
    required this.limit,
    required this.maxPayout,
    required this.entries,
    required this.nextCursor,
  });

  factory Data17.fromJson(Map<String, Object?> json) => _$Data17FromJson(json);

  final String balance;
  final String held;
  final String limit;
  @JsonKey(name: 'max_payout')
  final String maxPayout;
  final List<Entries> entries;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data17ToJson(this);
}
