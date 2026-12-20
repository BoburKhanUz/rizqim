// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device26.dart';
import 'store5.dart';
import 'branch22.dart';
import 'branches5.dart';
import 'app_release.dart';

part 'data385.g.dart';

@JsonSerializable()
class Data385 {
  const Data385({
    required this.device,
    required this.store,
    required this.branch,
    required this.branches,
    required this.appRelease,
  });

  factory Data385.fromJson(Map<String, Object?> json) =>
      _$Data385FromJson(json);

  final Device26 device;
  final Store5? store;
  final Branch22? branch;
  final List<Branches5> branches;
  @JsonKey(name: 'app_release')
  final AppRelease? appRelease;

  Map<String, Object?> toJson() => _$Data385ToJson(this);
}
