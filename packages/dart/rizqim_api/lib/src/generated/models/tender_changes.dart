// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'tender_changes.g.dart';

@JsonSerializable()
class TenderChanges {
  const TenderChanges({required this.count, required this.amount});

  factory TenderChanges.fromJson(Map<String, Object?> json) =>
      _$TenderChangesFromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$TenderChangesToJson(this);
}
