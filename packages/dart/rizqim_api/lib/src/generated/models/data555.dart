// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device29.dart';
import 'store11.dart';
import 'branch23.dart';
import 'branches11.dart';
import 'app_release.dart';

part 'data555.g.dart';

@JsonSerializable()
class Data555 {
  const Data555({
    required this.device,
    required this.store,
    required this.branch,
    required this.branches,
    required this.appRelease,
  });

  factory Data555.fromJson(Map<String, Object?> json) =>
      _$Data555FromJson(json);

  final Device29 device;
  final Store11? store;
  final Branch23? branch;
  final List<Branches11> branches;
  @JsonKey(name: 'app_release')
  final AppRelease? appRelease;

  Map<String, Object?> toJson() => _$Data555ToJson(this);
}
