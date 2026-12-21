// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'funnel_step.dart';

part 'steps.g.dart';

@JsonSerializable()
class Steps {
  const Steps({
    required this.step,
    required this.sessions,
    required this.ofPrevious,
    required this.ofFirst,
  });

  factory Steps.fromJson(Map<String, Object?> json) => _$StepsFromJson(json);

  final FunnelStep step;
  final int sessions;
  @JsonKey(name: 'of_previous')
  final String? ofPrevious;
  @JsonKey(name: 'of_first')
  final String? ofFirst;

  Map<String, Object?> toJson() => _$StepsToJson(this);
}
