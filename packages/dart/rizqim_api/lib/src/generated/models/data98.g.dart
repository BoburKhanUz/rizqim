// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data98.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data98 _$Data98FromJson(Map<String, dynamic> json) => Data98(
  branchId: (json['branch_id'] as num).toInt(),
  modules: Modules.fromJson(json['modules'] as Map<String, dynamic>),
  plans: (json['plans'] as List<dynamic>)
      .map((e) => e as List<dynamic>)
      .toList(),
);

Map<String, dynamic> _$Data98ToJson(Data98 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'modules': instance.modules,
  'plans': instance.plans,
};
