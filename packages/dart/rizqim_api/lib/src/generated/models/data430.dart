// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device26.dart';
import 'store6.dart';
import 'branch22.dart';
import 'branches6.dart';
import 'app_release.dart';

part 'data430.g.dart';

@JsonSerializable()
class Data430 {
  const Data430({
    required this.device,
    required this.store,
    required this.branch,
    required this.branches,
    required this.appRelease,
  });

  factory Data430.fromJson(Map<String, Object?> json) =>
      _$Data430FromJson(json);

  final Device26 device;
  final Store6? store;
  final Branch22? branch;
  final List<Branches6> branches;
  @JsonKey(name: 'app_release')
  final AppRelease? appRelease;

  Map<String, Object?> toJson() => _$Data430ToJson(this);
}
