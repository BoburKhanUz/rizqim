// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'counts.g.dart';

@JsonSerializable()
class Counts {
  const Counts({
    required this.draft,
    required this.lead,
    required this.agreed,
    required this.inReview,
    required this.returned,
    required this.approved,
    required this.open,
    required this.released,
  });

  factory Counts.fromJson(Map<String, Object?> json) => _$CountsFromJson(json);

  final int draft;
  final int lead;
  final int agreed;
  @JsonKey(name: 'in_review')
  final int inReview;
  final int returned;
  final int approved;
  final int open;
  final int released;

  Map<String, Object?> toJson() => _$CountsToJson(this);
}
