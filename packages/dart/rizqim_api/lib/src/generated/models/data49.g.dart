// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data49.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data49 _$Data49FromJson(Map<String, dynamic> json) => Data49(
  branchId: (json['branch_id'] as num).toInt(),
  modules: Modules.fromJson(json['modules'] as Map<String, dynamic>),
  plans: (json['plans'] as List<dynamic>)
      .map((e) => e as List<dynamic>)
      .toList(),
);

Map<String, dynamic> _$Data49ToJson(Data49 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'modules': instance.modules,
  'plans': instance.plans,
};
